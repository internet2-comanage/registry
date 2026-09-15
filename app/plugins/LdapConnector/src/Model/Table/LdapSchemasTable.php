<?php
declare(strict_types=1);

namespace LdapConnector\Model\Table;

/**
 * LdapSchemasTable
 *
 * This class represents the table definition for LDAP Schemas within the LdapConnector plugin.
 *
 * @link   https://www.internet2.edu/comanage COmanage Project
 * @since  COmanage Registry v5.3.0
 */

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use Cake\ORM\TableRegistry;
use App\Lib\Util\StringUtilities;

class LdapSchemasTable extends Table {
  use \App\Lib\Traits\AutoViewVarsTrait;
  use \App\Lib\Traits\ChangelogBehaviorTrait;
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\HistoryTrait;
  use \App\Lib\Traits\LabeledLogTrait;
  use \App\Lib\Traits\LayoutTrait;
  use \App\Lib\Traits\PermissionsTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\TableMetaTrait;
  use \App\Lib\Traits\ValidationTrait;
  use \App\Lib\Traits\PluggableModelTrait;


  /**
   * Initialize method
   *
   * Configures the LdapSchemasTable, including behaviors, associations, and other table settings.
   *
   * @param array $config Table configuration array.
   * @return void
   * @since  COmanage Registry v5.3.0
   */
  public function initialize(array $config): void {
    parent::initialize($config);

    $this->addBehavior('Changelog');
    $this->addBehavior('Log');
    $this->addBehavior('Timestamp');

    $this->setTableType(\App\Lib\Enum\TableTypeEnum::Configuration);

    $this->belongsTo('LdapConnector.LdapProvisioners');

    $this->setPrimaryLink(['LdapConnector.ldap_provisioner_id']);
    $this->setRequiresCO(true);
    $this->setDisplayField('description');
    $this->setRedirectGoal('self');
    $this->setRedirectGoal(action: 'delete', goal: 'deleted');

    $this->bindPluggableRelations();

    $this->setAutoViewVars([
      'plugins' => [
        'type'        => 'plugin',
        'pluginType'  => 'ldap_schema'
      ],
      'statuses' => [
        'type'  => 'enum',
        'class' => 'SuspendableStatusEnum'
      ],
      'telephoneNumberTypes' => [
        'type' => 'type',
        'attribute' => 'TelephoneNumbers.type'
      ],
      'addressTypes' => [
        'type' => 'type',
        'attribute' => 'Addresses.type'
      ]
    ]);

    $this->setPermissions([
      'entity' => [
        'configure' => ['platformAdmin', 'coAdmin'],
        'delete' => ['platformAdmin', 'coAdmin'],
        'edit' => ['platformAdmin', 'coAdmin'],
        'view' => ['platformAdmin', 'coAdmin']
      ],
      'table' => [
        'add' => ['platformAdmin', 'coAdmin'],
        'index'   => ['platformAdmin', 'coAdmin'],
        'save'    => ['platformAdmin', 'coAdmin'],
        'deleted' => ['platformAdmin', 'coAdmin'],
      ]
    ]);
  }

  /**
   * After saving a new LdapSchema, auto-create the corresponding schema plugin row.
   * On update, synchronize status changes to the corresponding schema plugin row.
   *
   * @param \Cake\Event\EventInterface $event Event
   * @param \Cake\Datasource\EntityInterface $entity Entity
   * @param \ArrayObject $options Save options
   * @return bool
   * @since COmanage Registry v5.3.0
   */
  public function localAfterSave(
    \Cake\Event\EventInterface $event,
    \Cake\Datasource\EntityInterface $entity,
    \ArrayObject $options
  ): bool {
    if (!$entity->isNew() || empty($entity->plugin)) {
      if (!empty($entity->plugin) && isset($entity->status)) {
        $schemaTable = $this->getSchemaPluginTable((string)$entity->plugin);
        $foreignKey = StringUtilities::tableToForeignKey($this);
        $schemaTable->updateAll(
          ['status' => $entity->status],
          [$foreignKey => $entity->id]
        );
      }
      return true;
    }

    $schemaTable = $this->getSchemaPluginTable((string)$entity->plugin);
    $this->createSchemaPluginRow($schemaTable, (int)$entity->id, $entity->status ?? null);

    return true;
  }

  /**
   * Get the schema plugin table instance from the configured plugin model string.
   *
   * @param string $pluginModel Eg "LdapConnector.PersonSchemas"
   * @return \Cake\ORM\Table
   * @since COmanage Registry v5.3.0
   */
  protected function getSchemaPluginTable(string $pluginModel): \Cake\ORM\Table
  {
    return TableRegistry::getTableLocator()->get($pluginModel);
  }

  /**
   * Create the schema plugin row (eg PersonSchemas row) pointing at this ldap_schema_id.
   *
   * @param \Cake\ORM\Table $schemaTable Schema plugin table
   * @param int $ldapSchemaId LdapSchemas.id
   * @param string|null $status Initial status to set (defaults to Active if null)
   * @return void
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  protected function createSchemaPluginRow(\Cake\ORM\Table $schemaTable, int $ldapSchemaId, ?string $status = null): void
  {
    $data = ['ldap_schema_id' => $ldapSchemaId];

    $tableSchema = $schemaTable->getSchema();
    if ($tableSchema->hasColumn('status')) {
      $data['status'] = $status ?? \App\Lib\Enum\SuspendableStatusEnum::Active;
    }

    $defs = $this->getSchemaPluginAttributeDefinitions($schemaTable);
    if (!empty($defs)) {
      foreach ($defs as $objectClass => $ocCfg) {
        $attrs = (array)($ocCfg['attributes'] ?? []);
        foreach ($attrs as $attrName => $attrCfg) {
          $colName = \Cake\Utility\Inflector::underscore($attrName);
          $typeColName = $colName . '_type_id';

          if ($tableSchema->hasColumn($typeColName) && !empty($attrCfg['default_type_id'])) {
            $data[$typeColName] = (int)$attrCfg['default_type_id'];
          }
          if ($tableSchema->hasColumn($colName) && !empty($attrCfg['required'])) {
            $data[$colName] = true;
          }
        }
      }
    }

    $schemaRow = $schemaTable->newEntity($data);

    $schemaTable->saveOrFail($schemaRow, ['validate' => false, 'checkRules' => false]);
  }

  /**
   * Fetch the schema plugin's attribute definitions.
   *
   * Convention: schema plugin table implements getAttributes(): array
   *
   * @param \Cake\ORM\Table $schemaTable Schema plugin table
   * @return array<string, mixed> Objectclass keyed definitions
   * @since COmanage Registry v5.3.0
   */
  protected function getSchemaPluginAttributeDefinitions(\Cake\ORM\Table $schemaTable): array
  {
    if (!method_exists($schemaTable, 'getAttributes')) {
      return [];
    }

    /** @var array<string, mixed> $defs */
    $defs = (array)$schemaTable->getAttributes();

    return $defs;
  }

  /**
   * Default validation rules
   *
   * Validates the default schema for the LDAP Schema table.
   *
   * @param \Cake\Validation\Validator $validator Validator instance.
   * @return \Cake\Validation\Validator
   * @since  COmanage Registry v5.3.0
   */
  public function validationDefault(Validator $validator): Validator {
    $schema = $this->getSchema();

    $validator->add('ldap_provisioner_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->notEmptyString('ldap_provisioner_id');

    $validator->integer('ldap_provisioner_id')->requirePresence('ldap_provisioner_id', 'create');
    $this->registerStringValidation($validator, $schema, 'plugin', true);
    $this->registerStringValidation($validator, $schema, 'status', true);
    $this->registerStringValidation($validator, $schema, 'description', false);

    return $validator;
  }

  /**
   * Build application integrity rules.
   *
   * @param RulesChecker $rules Rules checker to be modified.
   * @return RulesChecker Modified rules checker with additional integrity rules.
   * @since  COmanage Registry v5.3.0
   */
  public function buildRules(RulesChecker $rules): RulesChecker
  {
    // A provisioner target can only have one instance of each schema plugin
    $rules->add(
      $rules->isUnique(
        ['ldap_provisioner_id', 'plugin'],
        'This LDAP Schema is already configured for this Provisioning Target'
      ),
      'uniquePluginPerProvisioner',
      ['errorField' => 'plugin']
    );

    return $rules;
  }
}
