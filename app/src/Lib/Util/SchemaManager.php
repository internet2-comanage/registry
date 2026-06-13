<?php
/**
 * COmanage Registry Schema Manager Utility
 *
 * Portions licensed to the University Corporation for Advanced Internet
 * Development, Inc. ("UCAID") under one or more contributor license agreements.
 * See the NOTICE file distributed with this work for additional information
 * regarding copyright ownership.
 *
 * UCAID licenses this file to you under the Apache License, Version 2.0
 * (the "License"); you may not use this file except in compliance with the
 * License. You may obtain a copy of the License at:
 *
 * http://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 * 
 * @link          https://www.internet2.edu/comanage COmanage Project
 * @package       registry
 * @since         COmanage Registry v5.0.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types = 1);

namespace App\Lib\Util;

use Cake\Console\ConsoleIo;

use Doctrine\DBAL\Schema\Comparator;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\SchemaDiff;

// Database schema management. We use Doctrine DBAL rather than Cake's migrations
// (phinx) because migrations make development annoying (want to add a field
// to a table after you've created it? that's a new migration!), and can't
// provide a single representation of a given table (since you're recording
// diffs, not desired end state). ADOdb (used in earlier versions) was hard to
// debug and poorly maintained. DBAL doesn't have a schema format (like axmls)
// but it does everything else, and specifying a schema format is easy.

class SchemaManager {
  use \App\Lib\Traits\LabeledLogTrait;

  // Console for output
  protected $io = null;

  // The database connection
  protected $conn = null;

  // The column library from the main config
  protected $columnLibrary = null;

  /**
   * Construct a new SchemaManager.
   * 
   * @since  COmanage Registry v5.0.0
   * @param  ConsoleIo  $io         Cake ConsoleIo object
   * @param  string     $connection Database connection name
   */

  public function __construct(?ConsoleIo $io=null, string $connection='default') {
    if($io) {
      $this->io = $io;
    }

    $this->conn = DBALConnection::factory($io, $connection);
  }

  /**
   * Apply a schema file.
   * 
   * @since  COmanage Registry v5.0.0
   * @param  string $schemaFile   Schema file to apply
   * @param  bool   $parseOnly    If true, attempt to parse the file only, but perform no other actions
   * @param  bool   $diffOnly     If true, generate a diff against the current database state, but do not apply it
   * @param  string $tablePrefix  String to prefix to table names
   */

  public function applySchemaFile(
    string  $schemaFile,
    bool    $parseOnly=false,
    bool    $diffOnly=false,
    string  $tablePrefix=""
  ) {
    if(!is_readable($schemaFile)) {
      throw new \RuntimeException(__d('error', 'file', [$schemaFile]));
    }
    
    $this->llog('debug', __d('command', 'db.schema', [$schemaFile]));
    
    $json = file_get_contents($schemaFile);
    
    $schemaConfig = json_decode($json);
    
    if(!$schemaConfig) {
      // json_last_error[_msg]() are pretty useless. If you are debugging here,
      // it's most likely because of one of the following:
      // - An unmatched brace { }
      // - A trailing comma (permitted in PHP but not JSON)
      // - Single quotes instead of double quotes
      throw new \RuntimeException(__d('error', 'schema.parse', [$schemaFile]));
    }

    // If there is a column library (which should only be in the main config),
    // cache it since plugins may reference it
    if(!empty($schemaConfig->columnLibrary)) {
      $this->columnLibrary = $schemaConfig->columnLibrary;
    }

    if(!$parseOnly) {
      $this->processSchema(schemaConfig: $schemaConfig, diffOnly: $diffOnly);
    }
  }

  /**
   * Apply an already parsed schema object.
   * 
   * @since  COmanage Registry v5.0.0
   * @param  object $schemaObject Schema object
   * @param  bool   $diffOnly     If true, generate a diff against the current database state, but do not apply it
   * @param  string $tablePrefix  String to prefix to table names
   */

  public function applySchemaObject(
    object $schemaObject,
    bool   $diffOnly=false,
    string $tablePrefix=""
  ) {
    if(!$this->columnLibrary) {
      // We need the column library from the core config
      $this->applySchemaFile(
        schemaFile: ROOT . DS . 'config' . DS . 'schema' . DS . 'schema.json',
        parseOnly: true,
        diffOnly: $diffOnly
      );
    }

    $this->processSchema(schemaConfig: $schemaObject, diffOnly: $diffOnly, tablePrefix: $tablePrefix);
  }

  /**
   * Process a schema object.
   * 
   * @since  COmanage Registry v5.0.0
   * @param  object $schemaConfig Schema object
   * @param  bool   $diffOnly     If true, generate a diff against the current database state, but do not apply it
   * @param  string $tablePrefix  String to prefix to table names
   */

  protected function processSchema(
    object  $schemaConfig,
    bool    $diffOnly=false,
    string  $tablePrefix=""
  ) {
    $schema = new Schema();

    // Walk through $schemaConfig and build our schema in DBAL format.
    
    foreach($schemaConfig->tables as $tName => $tCfg) {
      $qualifiedTableName = $this->conn->qualifyTableName($tablePrefix.$tName);
      $table = $schema->createTable($qualifiedTableName);
      
      // Defer index/unique creation until the very end of table definition
      $pendingIndexes = [];
      $pendingUniques = [];

      // Counter for auto-generated "_imN" index names (shared across MVEA + sourced)
      $imIndexCounter = 1;

      foreach($tCfg->columns as $cName => $cCfg) {
        // We allow "inherited" definitions from the fieldLibrary, so merge together
        // the configurations (if appropriate)
        
        $colCfg = (object)array_merge((isset($this->columnLibrary->columns->$cName)
                                       ? (array)$this->columnLibrary->columns->$cName
                                       : []),
                                      (array)$cCfg);
        
        if(!isset($colCfg->type)) {
          throw new \RuntimeException(__d('error', 'schema.column', [$tName, $cName]));
        }
        
        // For type definitions see https://www.doctrine-project.org/projects/doctrine-dbal/en/4.2/reference/types.html#types
        // However, we'll also support a special "shortcut" notation for certain common pseudo-types.

        if($colCfg->type == 'enum') {
          // It's unlikely that we'll ever need to universally change the width of every
          // enum field, but by declaring an enum type the configuration becomes a bit clearer

          $colCfg->type = 'string';

          if(empty($colCfg->size)) {
            // Only set the length if not already set, to allow per-field overrides
            $colCfg->size = 2;
          }
        } elseif($colCfg->type == "path") {
          // The maximum path length (and maximum component length) vary by operating system,
          // but in general will at least be 256 chars.

          $colCfg->type = 'string';
          if(empty($colCfg->size)) {
            // Only set the length if not already set, to allow per-field overrides
            $colCfg->size = 256;
          }
        } elseif($colCfg->type == "url") {
          // There's not a formal limit on the length of a URL, though updated RFC guidance
          // is about 8k, historic browser limitations were about 2k, and search engines also
          // apparently don't like > 2k. In general, URLs entered into the configuration
          // will be much shorter (usually < 80 chars, and almost always < 160), so we'll set
          // this to 512. By doing this here rather than on each field in the schema files
          // it'll be easy to make it universally longer, if desired.

          $colCfg->type = 'string';
          if(empty($colCfg->size)) {
            // Only set the length if not already set, to allow per-field overrides
            $colCfg->size = 512;
          }
        }

        $options = [];
        
        if(isset($colCfg->autoincrement)) {
          $options['autoincrement'] = $colCfg->autoincrement;
        }
        
        if($colCfg->type == "string") {
          $options['length'] = $colCfg->size;
        }
        
        if(isset($colCfg->notnull)) {
          $options['notnull'] = $colCfg->notnull;
        } else {
          $options['notnull'] = false;
        }
        
        $table->addColumn($cName, $colCfg->type, $options);
        
        if(isset($colCfg->primarykey) && $colCfg->primarykey) {
          $table->setPrimaryKey(["id"]);
        }
        
        if(isset($colCfg->foreignkey)) {
          $foreignTableName = $this->conn->qualifyTableName($tablePrefix.$colCfg->foreignkey->table);

          $fkName = $tablePrefix.$tName . "_" . $cName . "_fkey";
          $fkName = $this->normalizeConstraintName($fkName);

          $table->addForeignKeyConstraint($foreignTableName,
                                          [$cName],
                                          [$colCfg->foreignkey->column],
                                          [],
                                          // We name our foreign keys the same way they
                                          // were previously named by adodb
                                          $fkName);
        }
      }
      
      if(isset($tCfg->clonable) && $tCfg->clonable) {
        // Duplicatable objects get uuid and cri fields

        // The DBAL "guid" type will map to the Postgres "uuid" type, and Postgres
        // will automatically create an optimal index for it. The column must allow
        // nulls because historical records (including changelog archives) will not
        // have UUIDs, and there may be cases where skeletal records are created
        // before an object is fully active.
        $table->addColumn("uuid", "guid", ['notnull' => false]);
        $pendingIndexes[] = [
          'columns' => ["uuid"],
          'name' => $tablePrefix.$tName."_id1",
          'flags' => [],
          'options' => []
        ];

        // While cri consists of deployer specific values, we want it searchable
        $table->addColumn("cri", "string", ['notnull' => false]);
        $pendingIndexes[] = [
          'columns' => ["cri"],
          'name' => $tablePrefix.$tName."_id2",
          'flags' => [],
          'options' => []
        ];

        // Flag indicating 
        $table->addColumn("do_not_clone", "boolean", ['notnull' => false]);
      }

      if(isset($tCfg->clone_relation) && $tCfg->clone_relation) {
        // Add metadata fields for Clonable Related Models. Eventually this setting
        // should probably be the default, and disabled when not needed (like changelog).
        
        // We call this "originalid" and not "original_id" because it's not a proper
        // foreign key, since minimally it crosses a CO (which would violate AR-GMR-2)
        // and maybe crosses CMPs (in which case it's a foreign key to another database).
        $table->addColumn("originalid", "integer", ['notnull' => false]);
        $pendingIndexes[] = [
          'columns' => ["originalid"],
          'name' => $tablePrefix.$tName."_icb",
          'flags' => [],
          'options' => []
        ];
      }
      
      // (For Registry) If MVEA models are specified, emit the appropriate
      // columns and indexes. MVEA attributes must be added before indexes, in
      // case the table has composite indexes referencing MVEA columns.
      
      if(!empty($tCfg->mvea)) {
        foreach($tCfg->mvea as $m) {
          $mColumn = $m . "_id";
          $fkTable = \Cake\Utility\Inflector::tableize($m);
          $foreignTableName = $this->conn->qualifyTableName($tablePrefix.$fkTable);
          
          // Insert a foreign key to this model and index it
          $table->addColumn($mColumn, "integer", ['notnull' => false]);

          $fkName = $tablePrefix.$tName . "_" . $mColumn . "_fkey";
          $fkName = $this->normalizeConstraintName($fkName);

          $table->addForeignKeyConstraint($foreignTableName, [$mColumn], ['id'], [], $fkName);

          $pendingIndexes[] = [
            'columns' => [$mColumn],
            'name' => $tablePrefix.$tName . "_im" . $imIndexCounter++,
            'flags' => [],
            'options' => []
          ];
        }

        // MVEA tables also support frozen flags
        $table->addColumn("frozen", "boolean", ['notnull' => false]);
      }
      
      if(isset($tCfg->indexes)) {
        // We don't autogenerate names for indexes so if the definition of an index
        // changes DBAL can just rebuild that index instead of recreating every index
        // on the table. (This should speed up schema updates vs ADOdb.) This does
        // require each index to be named in the schema file, but we had to do that
        // in axmls too, even though it rebuilt every index every time through.
        
        foreach($tCfg->indexes as $iName => $iCfg) {
          // $flags and $options as passed to Index(), but otherwise undocumented
          $flags = [];
          $options = [];
          
          // Support schema.json formats:
          // - columns: ["colA", "colB"]
          // - columns: [{"name":"colA","length":255}, "colB"]
          $indexColumns = [];
          $lengths = [];
          $hasLengths = false;

          foreach($iCfg->columns as $col) {
            if(is_string($col)) {
              $indexColumns[] = $col;
              $lengths[] = null;
            } elseif(is_object($col) && !empty($col->name) && is_string($col->name)) {
              $indexColumns[] = $col->name;

              if(isset($col->length)) {
                $lengths[] = (int)$col->length;
                $hasLengths = true;
              } else {
                $lengths[] = null;
              }
            } else {
              throw new \RuntimeException(__d('error', 'schema.parse', ['Invalid index column definition for ' . $tName . '.' . $iName]));
            }
          }

          // Doctrine DBAL uses the 'lengths' option for MySQL prefix indexes
          if($hasLengths && method_exists($this->conn, 'isMySQL') && $this->conn->isMySQL()) {
            $options['lengths'] = $lengths;
          }

          if(isset($iCfg->unique) && $iCfg->unique) {
            $pendingUniques[] = [
              'columns' => $indexColumns,
              'name' => $tablePrefix.$iName,
              'flags' => $flags,
              'options' => $options
            ];
          } else {
            $pendingIndexes[] = [
              'columns' => $indexColumns,
              'name' => $tablePrefix.$iName,
              'flags' => $flags,
              'options' => $options
            ];
          }
        }
      }
      
      // (For Registry) If an attribute is "sourced" it is a CO Person attribute
      // that is copied via a Pipeline from an External Identity that was created from
      // an External Identity Source, so we need a foreign key into ourself.
      
      if(isset($tCfg->sourced) && $tCfg->sourced) {
        $sColumn = "source_" . $tablePrefix.\Cake\Utility\Inflector::singularize($tName) . "_id";
        $foreignTableName = $this->conn->qualifyTableName($tablePrefix.$tName);
        
        // Insert a foreign key to this model and index it
        $table->addColumn($sColumn, "integer", ['notnull' => false]);

        $fkName = $tablePrefix.$tName . "_" . $sColumn . "_fkey";
        $fkName = $this->normalizeConstraintName($fkName);

        $table->addForeignKeyConstraint($foreignTableName, [$sColumn], ['id'], [], $fkName);

        $pendingIndexes[] = [
          'columns' => [$sColumn],
          'name' => $tablePrefix.$tName . "_im" . $imIndexCounter++,
          'flags' => [],
          'options' => []
        ];
      }
      
      // If this table uses TreeBehavior, emit the appropriate columnsand indexes.
      if(isset($tCfg->tree) && $tCfg->tree) {
        // Cake's TreeBehavior uses three columns: parent_id (which fks back to the
        // same table, similar to source_foo), lft, and rght. The recommendation is
        // to index parent_id (which we would do anyway since DBAL wants to put indexes
        // on all fks) and lft.

        $foreignTableName = $this->conn->qualifyTableName($tablePrefix.$tName);
        
        // Insert a foreign key to this model and index it
        $table->addColumn("parent_id", "integer", ['notnull' => false]);

        $fkName = $tablePrefix.$tName . "_parent_id_fkey";
        $fkName = $this->normalizeConstraintName($fkName);

        $table->addForeignKeyConstraint($foreignTableName, ["parent_id"], ['id'], [], $fkName);

        $pendingIndexes[] = [
          'columns' => ["parent_id"],
          'name' => $tablePrefix.$tName."_it1",
          'flags' => [],
          'options' => []
        ];

        // Add the other columns
        $table->addColumn("lft", "integer", ['notnull' => false]);
        $pendingIndexes[] = [
          'columns' => ["lft"],
          'name' => $tablePrefix.$tName."_it2",
          'flags' => [],
          'options' => []
        ];

        $table->addColumn("rght", "integer", ['notnull' => false]);
      }
      
      // Default is to insert timestamp and changelog fields, unless disabled
      
      if(!isset($tCfg->timestamps) || $tCfg->timestamps) {
        // Insert Cake metadata fields
        $table->addColumn("created", "datetime");
        $table->addColumn("modified", "datetime", ['notnull' => false]);
      }
      
      if(!isset($tCfg->changelog) || $tCfg->changelog) {
        // Insert ChangelogBehavior metadata fields
        $clColumn = \Cake\Utility\Inflector::singularize($tName) . "_id";
        $table->addColumn($clColumn, "integer", ['notnull' => false]);
        $table->addColumn("revision", "integer", ['notnull' => false]);
        $table->addColumn("deleted", "boolean", ['notnull' => false]);
        $table->addColumn("actor_identifier", "string", ['length' => 256, 'notnull' => false]);

        $fkName = $tName . "_" . $clColumn . "_fkey";
        $fkName = $this->normalizeConstraintName($fkName);

        $table->addForeignKeyConstraint($table, [$clColumn], ['id'], [], $fkName);

        $pendingIndexes[] = [
          'columns' => [$clColumn],
          'name' => $tablePrefix.$tName . "_icl",
          'flags' => [],
          'options' => []
        ];
      }

      // Create deferred unique constraints and indexes last (so they can refer to any columns)
      foreach($pendingUniques as $u) {
        $table->addUniqueConstraint($u['columns'], $u['name'], $u['flags'], $u['options']);
      }

      foreach($pendingIndexes as $idx) {
        $table->addIndex($idx['columns'], $idx['name'], $idx['flags'], $idx['options']);
      }
    }
    
    // This is the SQL that represents the desired state of the database
    $toSql = $schema->toSql($this->conn->getDatabasePlatform());
    
    // SchemaManager provides info about the database
    $sm = $this->conn->createSchemaManager();
    
    // The is the current database representation
    $curSchema = $sm->createSchema();
    
    $fromSql = $curSchema->toSql($this->conn->getDatabasePlatform());
    
    try {
      // We manually call compare so we can get the SchemaDiff object. We need
      // this for toSaveSql(), which we use to avoid dropping undocumented tables
      // (like the matchgrids, which are dynamically created and so won't be in the
      // schema file).
      $comparator = new Comparator();
      $schemaDiff = $comparator->compareSchemas($curSchema, $schema);
      
      $diffSql = $schemaDiff->toSaveSql($this->conn->getDatabasePlatform());
      
      // We don't start a transaction since in general we always want to move to
      // the desired state, and if we fail in flight it's probably a bug that
      // needs to be fixed.
      
      foreach($diffSql as $sql) {
        if($this->io) $this->io->out($sql);
        
        if($this->conn->driver == 'Cake\Database\Driver\Postgres'
           && preg_match("/^DROP SEQUENCE [a-z]*_id_seq/", $sql)) {
          // Remove the DROP SEQUENCE statements in $fromSql because they're Postgres automagic
          // being misinterpreted. (Note toSaveSql might mask this now.)
          // XXX Maybe debug and file a PR to not emit DROP SEQUENCE on PG for autoincrementesque fields?
          if($this->io) $this->io->out("Skipping sequence drop");
        } else {
          if(!$diffOnly) {
            $stmt = $this->conn->executeQuery($sql);
            // $stmt just returns the query string so we don't bother examining it
          }
        }
      }

      $this->alog('debug', $diffSql);
    }
    catch(\Exception $e) {
      if($this->io) $this->io->out($e->getMessage());
      else throw new \RuntimeException($e->getMessage());
    }
    
    // We might run bin/cake schema_cache clear or
    // bin/cake schema_cache build --connection default
    // but so far we don't have an example indicating it's needed.
  }

  /**
   * Shorten a constraint name to satisfy MySQL identifier limits (64 chars).
   * Postgres is not affected, so callers should use this only for MySQL.
   *
   * @param string $constraintName
   * @param int $maxLength
   * @return string
   */
  protected function shortenConstraintName(string $constraintName, int $maxLength = 64): string {
    if(strlen($constraintName) <= $maxLength) {
      return $constraintName;
    }

    $listOfWords = explode('_', $constraintName);

    foreach($listOfWords as $idx => $word) {
      if(strlen($word) > 3) {
        $partialPostfix = substr($word, 3);
        $partialPostfix = str_ireplace(['a','e','i','o','u',' '], '', $partialPostfix);
        $listOfWords[$idx] = substr($word, 0, 3) . $partialPostfix;
      }
    }

    $newName = implode('_', $listOfWords);

    if(strlen($newName) <= $maxLength) {
      return $newName;
    }

    // Final fallback: keep prefix and add a deterministic hash suffix to avoid collisions.
    $hash = substr(sha1($constraintName), 0, 12);
    $suffix = '_' . $hash;

    $keep = $maxLength - strlen($suffix);
    if($keep < 1) {
      // Defensive: should never happen with maxLength=64, but ensure non-empty.
      return substr($hash, 0, $maxLength);
    }

    return substr($newName, 0, $keep) . $suffix;
  }

  /**
   * Normalize a constraint name for the active database.
   *
   * @param string $constraintName
   * @return string
   */
  protected function normalizeConstraintName(string $constraintName): string {
    if(method_exists($this->conn, 'isMySQL') && $this->conn->isMySQL()) {
      return $this->shortenConstraintName($constraintName, 64);
    }

    return $constraintName;
  }

}
