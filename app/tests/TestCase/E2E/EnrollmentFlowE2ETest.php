<?php
declare(strict_types=1);

namespace App\Test\TestCase\E2E;

use App\Lib\Enum\AllTernaryEnum;
use App\Lib\Enum\EnrollmentActorEnum;
use App\Lib\Enum\EnrollmentAuthzEnum;
use App\Lib\Enum\SuspendableStatusEnum;
use App\Lib\Enum\TemplateableStatusEnum;
use App\Test\Support\TestEnvSourceFactory;
use App\Test\Support\TestPlatformAdminFactory;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('e2e-saml')]
final class EnrollmentFlowE2ETest extends TestCase
{
    public function testPlatformAdminSeeding(): void
    {
        $admin = TestPlatformAdminFactory::ensurePlatformAdminExists(
            username: 'admin',
            givenName: 'Admin',
            familyName: 'User'
        );

        $this->assertGreaterThan(0, $admin['co_id']);
        $this->assertGreaterThan(0, $admin['person_id']);
        $this->assertSame('admin', $admin['username']);

        $Identifiers = TableRegistry::getTableLocator()->get('Identifiers');

        $identifierRecord = $Identifiers->find()
            ->contain(['People.Names', 'People.GroupMembers'])
            ->where([
                'Identifiers.identifier' => 'admin',
                'Identifiers.login' => true,
                'Identifiers.status' => SuspendableStatusEnum::Active,
            ])
            ->first();

        $this->assertNotNull($identifierRecord, 'Expected admin identifier record to exist in database');
        $this->assertSame($admin['person_id'], (int)$identifierRecord->person_id);
    }

    public function testEnvSourceAndEnrollmentFlowSeeding(): void
    {
        // 1. Ensure Platform CO (CO 1) exists first
        $admin = TestPlatformAdminFactory::ensurePlatformAdminExists();
        $this->assertSame(1, $admin['co_id']);

        // 2. Ensure non-COmanage CO (CO 2) and flow similar to 1536 are seeded
        $flowData = TestEnvSourceFactory::createEnrollmentFlowWithEnvSource(
            coName: 'TestCO',
            flowName: 'Sign up',
            couName: 'example.vo'
        );

        $this->assertSame(2, $flowData['co_id']);
        $this->assertGreaterThan(0, $flowData['cou_id']);
        $this->assertGreaterThan(0, $flowData['pipeline_id']);
        $this->assertGreaterThan(0, $flowData['eis_id']);
        $this->assertGreaterThan(0, $flowData['env_source_id']);
        $this->assertGreaterThan(0, $flowData['enrollment_flow_id']);
        $this->assertGreaterThan(0, $flowData['message_template_id']);

        $locator = TableRegistry::getTableLocator();
        $Cous = $locator->get('Cous');
        $Pipelines = $locator->get('Pipelines');
        $ExternalIdentitySources = $locator->get('ExternalIdentitySources');
        $EnvSources = $locator->get('EnvSource.EnvSources');
        $EnrollmentFlows = $locator->get('EnrollmentFlows');
        $EnrollmentFlowSteps = $locator->get('EnrollmentFlowSteps');
        $IdentifierCollectors = $locator->get('CoreEnroller.IdentifierCollectors');
        $AttributeCollectors = $locator->get('CoreEnroller.AttributeCollectors');
        $EnrollmentAttributes = $locator->get('CoreEnroller.EnrollmentAttributes');
        $EmailVerifiers = $locator->get('CoreEnroller.EmailVerifiers');
        $EnvSourceCollectors = $locator->get('EnvSource.EnvSourceCollectors');

        // 1. Verify COU
        $cou = $Cous->get($flowData['cou_id']);
        $this->assertSame('example.vo', $cou->name);
        $this->assertSame(2, (int)$cou->co_id);

        // 2. Verify Pipeline
        $pipeline = $Pipelines->get($flowData['pipeline_id']);
        $this->assertSame(2, (int)$pipeline->co_id);
        $this->assertSame(SuspendableStatusEnum::Active, $pipeline->status);
        $this->assertSame($flowData['cou_id'], (int)$pipeline->sync_cou_id);

        // 3. Verify ExternalIdentitySources
        $eis = $ExternalIdentitySources->get($flowData['eis_id']);
        $this->assertSame('EnvSource.EnvSources', $eis->plugin);
        $this->assertSame($flowData['pipeline_id'], (int)$eis->pipeline_id);

        // 4. Verify EnvSources configuration
        $envSource = $EnvSources->get($flowData['env_source_id']);
        $this->assertSame($flowData['eis_id'], (int)$envSource->external_identity_source_id);
        $this->assertSame('mail', $envSource->env_mail);
        $this->assertSame('givenName', $envSource->env_name_given);
        $this->assertSame('sn', $envSource->env_name_family);
        $this->assertSame('eppn', $envSource->env_identifier_eppn);

        // 5. Verify Enrollment Flow
        $flow = $EnrollmentFlows->get($flowData['enrollment_flow_id']);
        $this->assertSame('Sign up', $flow->name);
        $this->assertSame(2, (int)$flow->co_id);
        $this->assertSame(TemplateableStatusEnum::Active, $flow->status);
        $this->assertSame(EnrollmentAuthzEnum::AuthUser, $flow->authz_type);

        // 6. Verify Step 1: IdentifierCollector
        $step1Id = $flowData['steps']['identifier_collector']['step_id'];
        $step1 = $EnrollmentFlowSteps->get($step1Id);
        $this->assertSame('CoreEnroller.IdentifierCollectors', $step1->plugin);
        $this->assertSame(EnrollmentActorEnum::Enrollee, $step1->actor_type);
        $this->assertSame(1, (int)$step1->ordr);

        $idCollector = $IdentifierCollectors->get($flowData['steps']['identifier_collector']['collector_id']);
        $this->assertSame($step1Id, (int)$idCollector->enrollment_flow_step_id);

        // 7. Verify Step 2: AttributeCollector (one instance)
        $step2Id = $flowData['steps']['attribute_collector']['step_id'];
        $step2 = $EnrollmentFlowSteps->get($step2Id);
        $this->assertSame('CoreEnroller.AttributeCollectors', $step2->plugin);
        $this->assertSame(EnrollmentActorEnum::Enrollee, $step2->actor_type);
        $this->assertSame(2, (int)$step2->ordr);

        $attrCollectorId = $flowData['steps']['attribute_collector']['collector_id'];
        $attrCollector = $AttributeCollectors->get($attrCollectorId);
        $this->assertSame($step2Id, (int)$attrCollector->enrollment_flow_step_id);

        $attributes = $EnrollmentAttributes->find()
            ->where(['attribute_collector_id' => $attrCollectorId])
            ->orderByAsc('ordr')
            ->all()
            ->toList();

        $this->assertCount(5, $attributes);
        $this->assertSame('cou_id', $attributes[0]->attribute);
        $this->assertSame((string)$flowData['cou_id'], $attributes[0]->default_value);
        $this->assertSame('emailAddress', $attributes[1]->attribute);
        $this->assertSame('affiliation_type_id', $attributes[2]->attribute);
        $this->assertSame('valid_from', $attributes[3]->attribute);
        $this->assertSame('valid_through', $attributes[4]->attribute);
        foreach ($attributes as $attribute) {
            // A NULL description breaks the AttributeCollector view (see TestEnvSourceFactory).
            $this->assertNotNull($attribute->description, "Attribute {$attribute->attribute} needs a description");
        }

        // 8. Verify Step 3: EmailVerifier
        $step3Id = $flowData['steps']['email_verifier']['step_id'];
        $step3 = $EnrollmentFlowSteps->get($step3Id);
        $this->assertSame('CoreEnroller.EmailVerifiers', $step3->plugin);
        $this->assertSame(EnrollmentActorEnum::Enrollee, $step3->actor_type);
        $this->assertSame(3, (int)$step3->ordr);

        $emailVerifier = $EmailVerifiers->get($flowData['steps']['email_verifier']['verifier_id']);
        $this->assertSame($step3Id, (int)$emailVerifier->enrollment_flow_step_id);
        $this->assertSame($flowData['message_template_id'], (int)$emailVerifier->message_template_id);
        $this->assertSame(AllTernaryEnum::One, $emailVerifier->mode);

        // 9. Verify Step 4: EnvSourceCollector
        $step4Id = $flowData['steps']['env_source_collector']['step_id'];
        $step4 = $EnrollmentFlowSteps->get($step4Id);
        $this->assertSame('EnvSource.EnvSourceCollectors', $step4->plugin);
        $this->assertSame(EnrollmentActorEnum::Enrollee, $step4->actor_type);
        $this->assertSame(4, (int)$step4->ordr);

        $collector4 = $EnvSourceCollectors->get($flowData['steps']['env_source_collector']['collector_id']);
        $this->assertSame($step4Id, (int)$collector4->enrollment_flow_step_id);
        $this->assertSame($flowData['eis_id'], (int)$collector4->external_identity_source_id);
    }

    public function testSAMLIdPAndShibbolethConfigArtifacts(): void
    {
        $baseDir = dirname(__DIR__, 2) . '/e2e/enrollmentflows';

        $this->assertFileExists($baseDir . '/config/ssp/authsources.php');
        $this->assertFileExists($baseDir . '/config/ssp/saml20-idp-hosted.php');
        $this->assertFileExists($baseDir . '/config/ssp/saml20-sp-remote.php');
        $this->assertFileExists($baseDir . '/config/shibboleth/shibboleth2.xml');
        $this->assertFileExists($baseDir . '/config/shibboleth/attribute-map.xml');
        $this->assertFileExists($baseDir . '/config/apache/comanage-e2e.conf');

        // Check dummy mailinator emails configured for SimpleSAMLphp
        $authSourcesContent = file_get_contents($baseDir . '/config/ssp/authsources.php');
        $this->assertStringContainsString('testuser@mailinator.com', $authSourcesContent);
        $this->assertStringContainsString('admin@mailinator.com', $authSourcesContent);
    }
}
