<?php
declare(strict_types=1);

// Load the web application's database and plugins without clearing caches or applying schema.
require_once dirname(__DIR__, 4) . '/vendor/autoload.php';
require_once dirname(__DIR__, 4) . '/config/bootstrap.php';

$connection = \Cake\Datasource\ConnectionManager::get('default');
// CakePHP 5 connections expose their settings via config(); there is no getConfig().
if (($connection->config()['database'] ?? null) !== 'registry_test') {
    throw new RuntimeException('E2E lookups require the isolated registry_test database');
}

$app = new \App\Application(dirname(__DIR__, 4) . '/config');
$app->bootstrap();
$app->pluginBootstrap();