<?php
declare(strict_types=1);

/**
 * CLI script to bootstrap COmanage database, Platform Admin (CO 1), Test CO (CO 2), example.vo COU, EnvSource pipeline, and Enrollment Flow.
 */

if (getenv('COMANAGE_REGISTRY_DATABASE_TEST') !== 'registry_test') {
    fwrite(STDERR, "E2E seeding requires an explicit registry_test database.\n");
    exit(1);
}

$bootstrapFile = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'bootstrap.php';
if (!file_exists($bootstrapFile)) {
    fwrite(STDERR, "Cannot locate test bootstrap at {$bootstrapFile}\n");
    exit(1);
}

require_once $bootstrapFile;

use App\Test\Support\TestEnvSourceFactory;
use App\Test\Support\TestPlatformAdminFactory;
use App\Test\Support\TestSmtpServerFactory;
use Cake\ORM\TableRegistry;

echo "========================================================\n";
echo "Bootstrapping COmanage Registry for E2E SAML Testing...\n";
echo "========================================================\n";

try {
    // 1. Seed / ensure Platform Administrator exists (CO 1: COmanage)
    echo "\n[1/2] Seeding Platform CO and Administrator...\n";
    $adminData = TestPlatformAdminFactory::ensurePlatformAdminExists(
        username: getenv('COMANAGE_REGISTRY_ADMIN_USERNAME_TEST') ?: 'admin',
        givenName: getenv('COMANAGE_REGISTRY_ADMIN_GIVEN_NAME_TEST') ?: 'Admin',
        familyName: getenv('COMANAGE_REGISTRY_ADMIN_FAMILY_NAME_TEST') ?: 'User'
    );
    echo "  - COmanage CO ID: " . $adminData['co_id'] . "\n";
    echo "  - Admin Person ID: " . $adminData['person_id'] . "\n";
    echo "  - Admin Username: " . $adminData['username'] . "\n";

    // 2. Seed / ensure non-COmanage CO (CO 2), example.vo COU, Pipeline, EnvSource, and Enrollment Flow
    echo "\n[2/2] Seeding Test CO, example.vo COU, Pipeline, EnvSource, and Enrollment Flow...\n";
    $flowData = TestEnvSourceFactory::createEnrollmentFlowWithEnvSource(
        coName: 'TestCO',
        flowName: 'Sign up',
        couName: 'example.vo'
    );

    echo "  - Test CO ID: " . $flowData['co_id'] . "\n";
    echo "  - COU (example.vo) ID: " . $flowData['cou_id'] . "\n";
    echo "  - Pipeline ID: " . $flowData['pipeline_id'] . "\n";
    echo "  - External Identity Source (EIS) ID: " . $flowData['eis_id'] . "\n";
    echo "  - EnvSource Config ID: " . $flowData['env_source_id'] . "\n";
    echo "  - Message Template ID: " . $flowData['message_template_id'] . "\n";
    echo "  - Enrollment Flow ID: " . $flowData['enrollment_flow_id'] . "\n";
    echo "  - Step 1 (IdentifierCollector) Step ID: " . $flowData['steps']['identifier_collector']['step_id'] . "\n";
    echo "  - Step 2 (AttributeCollector) Step ID: " . $flowData['steps']['attribute_collector']['step_id'] . "\n";
    echo "  - Step 3 (EmailVerifier) Step ID: " . $flowData['steps']['email_verifier']['step_id'] . "\n";
    echo "  - Step 4 (EnvSourceCollector) Step ID: " . $flowData['steps']['env_source_collector']['step_id'] . "\n";

    TestSmtpServerFactory::ensureSmtpServerExists(
        $flowData['co_id'],
        getenv('COMANAGE_REGISTRY_DATABASE_HOST_TEST') ?: '127.0.0.1'
    );

    $attributeFields = [];
    foreach (TableRegistry::getTableLocator()->get('CoreEnroller.EnrollmentAttributes')->find()
        ->where(['attribute_collector_id' => $flowData['steps']['attribute_collector']['collector_id']]) as $attribute) {
        $attributeFields[$attribute->attribute] = 'field-' . $attribute->id;
    }

    $baseUrl = getenv('COMANAGE_BASE_URL') ?: 'https://localhost';
    $seedOutput = [
        'co_id' => $flowData['co_id'],
        'cou_id' => $flowData['cou_id'],
        'pipeline_id' => $flowData['pipeline_id'],
        'eis_id' => $flowData['eis_id'],
        'env_source_id' => $flowData['env_source_id'],
        'message_template_id' => $flowData['message_template_id'],
        'enrollment_flow_id' => $flowData['enrollment_flow_id'],
        'start_url' => "/registry/enrollment-flows/start/{$flowData['enrollment_flow_id']}",
        'full_start_url' => "{$baseUrl}/registry/enrollment-flows/start/{$flowData['enrollment_flow_id']}",
        'base_url' => $baseUrl,
        'test_user' => [
            'username' => 'testuser',
            'password' => 'password',
            'given_name' => 'Test',
            'family_name' => 'User',
            'email' => 'testuser@mailinator.com',
            'eppn' => 'testuser@example.com',
        ],
        'attribute_fields' => $attributeFields,
        'steps' => $flowData['steps'],
    ];

    $jsonEncoded = json_encode($seedOutput, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

    // Save to test directory and /tmp for flexible test runner access
    $seedJsonPath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'seed-data.json';
    file_put_contents($seedJsonPath, $jsonEncoded);
    file_put_contents('/tmp/e2e-seed-output.json', $jsonEncoded);

    echo "\nSeed data written to:\n  - {$seedJsonPath}\n  - /tmp/e2e-seed-output.json\n";

    echo "\nCOmanage Registry seeded successfully for E2E SAML Enrollment flow.\n";
    exit(0);
} catch (\Throwable $e) {
    fwrite(STDERR, "\nERROR bootstrapping COmanage: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n");
    exit(1);
}
