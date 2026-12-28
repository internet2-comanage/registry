<?php
declare(strict_types=1);

namespace App\Test\Support;

use App\Lib\Enum\AllTernaryEnum;
use App\Lib\Enum\EnrollmentActorEnum;
use App\Lib\Enum\EnrollmentAuthzEnum;
use App\Lib\Enum\MatchStrategyEnum;
use App\Lib\Enum\DeletedRoleStatusEnum;
use App\Lib\Enum\MessageFormatEnum;
use App\Lib\Enum\MessageTemplateContextEnum;
use App\Lib\Enum\StatusEnum;
use App\Lib\Enum\SuspendableStatusEnum;
use App\Lib\Enum\SyncModeEnum;
use App\Lib\Enum\TemplateableStatusEnum;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;

final class TestEnvSourceFactory
{
  /**
   * @var array<string, array{
   *   co_id: int,
   *   pipeline_id: int,
   *   eis_id: int,
   *   env_source_id: int
   * }>
   */
  private static array $installedCache = [];

  /**
   * Ensure a COU exists under the specified CO.
   *
   * @param int $coId CO ID
   * @param string $couName COU Name
   * @param string $couDescription COU Description
   * @return int COU ID
   */
  public static function ensureCouExists(
    int $coId,
    string $couName = 'example.vo',
    string $couDescription = 'Example VO COU'
  ): int {
    /** @var \App\Model\Table\CousTable $Cous */
    $Cous = TableRegistry::getTableLocator()->get('Cous');

    $cou = $Cous->find()
      ->where([
        'co_id' => $coId,
        'name' => $couName,
      ])
      ->first();

    if ($cou !== null) {
      return (int)$cou->id;
    }

    $cou = $Cous->newEntity([
      'co_id' => $coId,
      'name' => $couName,
      'description' => $couDescription,
    ]);

    $Cous->saveOrFail($cou, ['checkRules' => false]);

    return (int)$cou->id;
  }

  /**
   * Ensure a Message Template exists for a CO.
   *
   * @param int $coId CO ID
   * @param string $context Context enum
   * @param string $description Template description
   * @param string $subject Message subject
   * @param string $bodyText Plaintext message body
   * @param string $format Message format enum
   * @return int Message Template ID
   */
  public static function ensureMessageTemplateExists(
    int $coId,
    string $context = MessageTemplateContextEnum::Verification,
    string $description = 'Verify Email',
    string $subject = 'Verify your Email',
    string $bodyText = 'Verify your Email: (@VERIFICATION_CODE)',
    string $format = MessageFormatEnum::PlainText
  ): int {
    /** @var \App\Model\Table\MessageTemplatesTable $MessageTemplates */
    $MessageTemplates = TableRegistry::getTableLocator()->get('MessageTemplates');

    $template = $MessageTemplates->find()
      ->where([
        'co_id' => $coId,
        'context' => $context,
        'description' => $description,
      ])
      ->first();

    if ($template !== null) {
      return (int)$template->id;
    }

    $template = $MessageTemplates->newEntity([
      'co_id' => $coId,
      'description' => $description,
      'status' => SuspendableStatusEnum::Active,
      'context' => $context,
      'format' => $format,
      'subject' => $subject,
      'body_text' => $bodyText,
    ]);

    $MessageTemplates->saveOrFail($template, ['checkRules' => false]);

    return (int)$template->id;
  }

  /**
   * Create or find a Pipeline, ExternalIdentitySource (EIS), and EnvSource configuration for a CO.
   *
   * @param string $coName Name of the Collaborative Organization
   * @param string $description EIS description
   * @param array<string, mixed> $configOverrides Overrides for EnvSources table fields
   * @return array{
   *   co_id: int,
   *   cou_id: int,
   *   pipeline_id: int,
   *   eis_id: int,
   *   env_source_id: int
   * }
   */
  public static function createPipelineAndEnvSource(
    string $coName = 'TestCO',
    string $description = 'Sign up',
    array $configOverrides = []
  ): array {
    $coId = TestCoFactory::ensureTestCoExists($coName);
    $couId = self::ensureCouExists($coId, 'example.vo');

    $locator = TableRegistry::getTableLocator();
    /** @var \App\Model\Table\TypesTable $Types */
    $Types = $locator->get('Types');
    /** @var \App\Model\Table\PipelinesTable $Pipelines */
    $Pipelines = $locator->get('Pipelines');
    /** @var \App\Model\Table\ExternalIdentitySourcesTable $ExternalIdentitySources */
    $ExternalIdentitySources = $locator->get('ExternalIdentitySources');
    $EnvSources = $locator->get('EnvSource.EnvSources');

    $connection = ConnectionManager::get('default');
    $connection->begin();

    try {
      $officialEmailTypeId = $Types->getTypeId(
        coId: $coId,
        attribute: 'EmailAddresses.type',
        value: 'official'
      );

      $memberAffiliationTypeId = $Types->getTypeId(
        coId: $coId,
        attribute: 'PersonRoles.affiliation_type',
        value: 'member'
      );

      $officialNameTypeId = $Types->getTypeId(
        coId: $coId,
        attribute: 'Names.type',
        value: 'official'
      );

      $campusAddressTypeId = $Types->getTypeId(
        coId: $coId,
        attribute: 'Addresses.type',
        value: 'campus'
      );

      $campusPhoneTypeId = $Types->getTypeId(
        coId: $coId,
        attribute: 'TelephoneNumbers.type',
        value: 'campus'
      );

      // 1. Ensure Pipeline exists
      $pipelineDescription = $description . ' Pipeline';
      $pipeline = $Pipelines->find()
        ->where([
          'co_id' => $coId,
          'description' => $pipelineDescription,
        ])
        ->first();

      if ($pipeline === null) {
        $pipeline = $Pipelines->newEntity([
          'co_id' => $coId,
          'description' => $pipelineDescription,
          'status' => SuspendableStatusEnum::Active,
          'match_strategy' => MatchStrategyEnum::NoMatching,
          'sync_status_on_delete' => DeletedRoleStatusEnum::Archived,
          'sync_status_on_create' => StatusEnum::Active,
          'sync_verify_email_addresses' => true,
          'match_email_address_type_id' => $officialEmailTypeId,
          'sync_affiliation_type_id' => $memberAffiliationTypeId,
          'sync_cou_id' => $couId,
        ]);
        $Pipelines->saveOrFail($pipeline, ['checkRules' => false]);
      }

      // 2. Ensure ExternalIdentitySources row exists
      $eisDescription = 'SAML EnvSource';
      $eis = $ExternalIdentitySources->find()
        ->where([
          'co_id' => $coId,
          'description' => $eisDescription,
          'plugin' => 'EnvSource.EnvSources',
        ])
        ->first();

      if ($eis === null) {
        $eis = $ExternalIdentitySources->newEntity([
          'co_id' => $coId,
          'pipeline_id' => (int)$pipeline->id,
          'description' => $eisDescription,
          'status' => SyncModeEnum::Full,
          'plugin' => 'EnvSource.EnvSources',
        ]);
        $ExternalIdentitySources->saveOrFail($eis, ['checkRules' => false]);
      }

      // 3. Ensure EnvSource plugin config row exists
      $envSource = $EnvSources->find()
        ->where(['external_identity_source_id' => (int)$eis->id])
        ->first();

      if ($envSource === null) {
        $defaultEnvConfig = [
          'external_identity_source_id' => (int)$eis->id,
          'sp_mode' => 'S',
          'mva_delimiter' => ';',
          'sync_on_login' => true,
          'default_affiliation_type_id' => $memberAffiliationTypeId,
          'address_type_id' => $campusAddressTypeId,
          'email_address_type_id' => $officialEmailTypeId,
          'name_type_id' => $officialNameTypeId,
          'telephone_number_type_id' => $campusPhoneTypeId,
          'env_identifier_sourcekey' => 'eppn',
          'env_mail' => 'mail',
          'env_name_given' => 'givenName',
          'env_name_family' => 'sn',
          'env_identifier_eppn' => 'eppn',
          'env_identifier_samlpairwiseid' => 'pairwise-id',
          'env_identifier_samlsubjectid' => 'subject-id',
        ];

        $envSource = $EnvSources->newEntity(array_merge($defaultEnvConfig, $configOverrides));
        $EnvSources->saveOrFail($envSource, ['checkRules' => false]);
      }

      $connection->commit();

      return [
        'co_id' => $coId,
        'cou_id' => $couId,
        'pipeline_id' => (int)$pipeline->id,
        'eis_id' => (int)$eis->id,
        'env_source_id' => (int)$envSource->id,
      ];
    } catch (\Throwable $e) {
      $connection->rollback();
      throw $e;
    }
  }

  /**
   * Create or find an Enrollment Flow configured similar to flow 1536 under the non-COmanage CO.
   *
   * @param string $coName Name of the Collaborative Organization
   * @param string $flowName Name of the Enrollment Flow
   * @param string $couName Name of the COU for assignment
   * @return array{
   *   co_id: int,
   *   cou_id: int,
   *   pipeline_id: int,
   *   eis_id: int,
   *   env_source_id: int,
   *   enrollment_flow_id: int,
   *   message_template_id: int,
   *   steps: array<string, array<string, int>>
   * }
   */
  public static function createEnrollmentFlowWithEnvSource(
    string $coName = 'TestCO',
    string $flowName = 'Sign up',
    string $couName = 'example.vo'
  ): array {
    $envSourceData = self::createPipelineAndEnvSource(
      coName: $coName,
      description: $flowName
    );

    $coId = $envSourceData['co_id'];
    $couId = $envSourceData['cou_id'];
    $pipelineId = $envSourceData['pipeline_id'];
    $eisId = $envSourceData['eis_id'];

    $locator = TableRegistry::getTableLocator();
    /** @var \App\Model\Table\TypesTable $Types */
    $Types = $locator->get('Types');
    /** @var \App\Model\Table\EnrollmentFlowsTable $EnrollmentFlows */
    $EnrollmentFlows = $locator->get('EnrollmentFlows');
    /** @var \App\Model\Table\EnrollmentFlowStepsTable $EnrollmentFlowSteps */
    $EnrollmentFlowSteps = $locator->get('EnrollmentFlowSteps');

    $IdentifierCollectors = $locator->get('CoreEnroller.IdentifierCollectors');
    $AttributeCollectors = $locator->get('CoreEnroller.AttributeCollectors');
    $EnrollmentAttributes = $locator->get('CoreEnroller.EnrollmentAttributes');
    $EmailVerifiers = $locator->get('CoreEnroller.EmailVerifiers');
    $EnvSourceCollectors = $locator->get('EnvSource.EnvSourceCollectors');

    $officialEmailTypeId = $Types->getTypeId(
      coId: $coId,
      attribute: 'EmailAddresses.type',
      value: 'official'
    );

    $memberAffiliationTypeId = $Types->getTypeId(
      coId: $coId,
      attribute: 'PersonRoles.affiliation_type',
      value: 'member'
    );

    $eppnTypeId = $Types->getTypeId(
      coId: $coId,
      attribute: 'Identifiers.type',
      value: 'eppn'
    );

    $msgTemplateId = self::ensureMessageTemplateExists($coId);

    $connection = ConnectionManager::get('default');
    $connection->begin();

    try {
      // 1. Ensure Enrollment Flow exists
      $flow = $EnrollmentFlows->find()
        ->where([
          'co_id' => $coId,
          'name' => $flowName,
        ])
        ->first();

      if ($flow === null) {
        $flow = $EnrollmentFlows->newEntity([
          'co_id' => $coId,
          'name' => $flowName,
          'status' => TemplateableStatusEnum::Active,
          'authz_type' => EnrollmentAuthzEnum::AuthUser,
        ]);
        $EnrollmentFlows->saveOrFail($flow, ['checkRules' => false]);
      }

      $flowId = (int)$flow->id;

      // 2. Step 1: IdentifierCollector
      $step1 = $EnrollmentFlowSteps->find()
        ->where([
          'enrollment_flow_id' => $flowId,
          'plugin' => 'CoreEnroller.IdentifierCollectors',
        ])
        ->first();

      if ($step1 === null) {
        $step1 = $EnrollmentFlowSteps->newEntity([
          'enrollment_flow_id' => $flowId,
          'description' => 'Collect Identifier',
          'plugin' => 'CoreEnroller.IdentifierCollectors',
          'actor_type' => EnrollmentActorEnum::Enrollee,
          'ordr' => 1,
          'status' => SuspendableStatusEnum::Active,
        ]);
        $EnrollmentFlowSteps->saveOrFail($step1, ['checkRules' => false]);
      }

      $collector1 = $IdentifierCollectors->find()
        ->where(['enrollment_flow_step_id' => (int)$step1->id])
        ->first();

      if ($collector1 === null) {
        $collector1 = $IdentifierCollectors->newEntity([
          'enrollment_flow_step_id' => (int)$step1->id,
          'type_id' => $eppnTypeId,
        ]);
        $IdentifierCollectors->saveOrFail($collector1, ['checkRules' => false]);
      }

      // 3. Step 2: AttributeCollector (one instance of AttributeCollector plugin)
      $step2 = $EnrollmentFlowSteps->find()
        ->where([
          'enrollment_flow_id' => $flowId,
          'plugin' => 'CoreEnroller.AttributeCollectors',
        ])
        ->first();

      if ($step2 === null) {
        $step2 = $EnrollmentFlowSteps->newEntity([
          'enrollment_flow_id' => $flowId,
          'description' => 'Collect Attributes',
          'plugin' => 'CoreEnroller.AttributeCollectors',
          'actor_type' => EnrollmentActorEnum::Enrollee,
          'ordr' => 2,
          'status' => SuspendableStatusEnum::Active,
        ]);
        $EnrollmentFlowSteps->saveOrFail($step2, ['checkRules' => false]);
      }

      $attrCollector = $AttributeCollectors->find()
        ->where(['enrollment_flow_step_id' => (int)$step2->id])
        ->first();

      if ($attrCollector === null) {
        $attrCollector = $AttributeCollectors->newEntity([
          'enrollment_flow_step_id' => (int)$step2->id,
        ]);
        $AttributeCollectors->saveOrFail($attrCollector, ['checkRules' => false]);
      }

      $attrCollectorId = (int)$attrCollector->id;

      // Attributes configuration for Step 2
      // Every attribute carries a description: CoreEnroller's fieldDiv only strips
      // fieldDescription when isset() (non-NULL), so a NULL description reaches
      // FieldHelper::formField() as an unknown named parameter and the view errors.
      $attributesConfig = [
        [
          'attribute' => 'cou_id',
          'label' => 'COU',
          'description' => 'Organizational unit to join',
          'required' => true,
          'modifiable' => true,
          'hidden' => false,
          'default_value' => (string)$couId,
          'status' => SuspendableStatusEnum::Active,
          'ordr' => 1,
        ],
        [
          'attribute' => 'emailAddress',
          'label' => 'Email',
          'description' => 'Email address to verify',
          'attribute_type' => $officialEmailTypeId,
          'attribute_mvea_parent' => 'Person',
          'required' => true,
          'modifiable' => true,
          'hidden' => false,
          'status' => SuspendableStatusEnum::Active,
          'ordr' => 2,
        ],
        [
          'attribute' => 'affiliation_type_id',
          'label' => 'Affiliation',
          'description' => 'Affiliation within the organizational unit',
          'default_value' => (string)$memberAffiliationTypeId,
          'required' => true,
          'modifiable' => true,
          'hidden' => false,
          'status' => SuspendableStatusEnum::Active,
          'ordr' => 3,
        ],
        [
          'attribute' => 'valid_from',
          'label' => 'Valid From',
          'description' => 'Role start date',
          'required' => false,
          'modifiable' => true,
          'hidden' => false,
          'status' => SuspendableStatusEnum::Active,
          'ordr' => 4,
        ],
        [
          'attribute' => 'valid_through',
          'label' => 'Valid Through',
          'description' => 'Role end date',
          'required' => false,
          'modifiable' => true,
          'hidden' => false,
          'status' => SuspendableStatusEnum::Active,
          'ordr' => 5,
        ],
      ];

      foreach ($attributesConfig as $attrData) {
        $existingAttr = $EnrollmentAttributes->find()
          ->where([
            'attribute_collector_id' => $attrCollectorId,
            'attribute' => $attrData['attribute'],
          ])
          ->first();

        if ($existingAttr === null) {
          $attrEntity = $EnrollmentAttributes->newEntity(array_merge([
            'attribute_collector_id' => $attrCollectorId,
          ], $attrData));
          $EnrollmentAttributes->saveOrFail($attrEntity, ['checkRules' => false]);
        }
      }

      // 4. Step 3: EmailVerifier
      $step3 = $EnrollmentFlowSteps->find()
        ->where([
          'enrollment_flow_id' => $flowId,
          'plugin' => 'CoreEnroller.EmailVerifiers',
        ])
        ->first();

      if ($step3 === null) {
        $step3 = $EnrollmentFlowSteps->newEntity([
          'enrollment_flow_id' => $flowId,
          'description' => 'Verify Email',
          'plugin' => 'CoreEnroller.EmailVerifiers',
          'actor_type' => EnrollmentActorEnum::Enrollee,
          'ordr' => 3,
          'status' => SuspendableStatusEnum::Active,
        ]);
        $EnrollmentFlowSteps->saveOrFail($step3, ['checkRules' => false]);
      }

      $emailVerifier = $EmailVerifiers->find()
        ->where(['enrollment_flow_step_id' => (int)$step3->id])
        ->first();

      if ($emailVerifier === null) {
        $emailVerifier = $EmailVerifiers->newEntity([
          'enrollment_flow_step_id' => (int)$step3->id,
          'mode' => AllTernaryEnum::One,
          'message_template_id' => $msgTemplateId,
          'request_validity' => 5,
          'enable_blockonfailure' => true,
          'verification_code_regex' => 'AN',
          'verification_code_length' => 8,
        ]);
        $EmailVerifiers->saveOrFail($emailVerifier, ['checkRules' => false]);
      }

      // 5. Step 4: EnvSourceCollector
      $step4 = $EnrollmentFlowSteps->find()
        ->where([
          'enrollment_flow_id' => $flowId,
          'plugin' => 'EnvSource.EnvSourceCollectors',
        ])
        ->first();

      if ($step4 === null) {
        $step4 = $EnrollmentFlowSteps->newEntity([
          'enrollment_flow_id' => $flowId,
          'description' => 'Collect Identity via EnvSource',
          'plugin' => 'EnvSource.EnvSourceCollectors',
          'actor_type' => EnrollmentActorEnum::Enrollee,
          'ordr' => 4,
          'status' => SuspendableStatusEnum::Active,
        ]);
        $EnrollmentFlowSteps->saveOrFail($step4, ['checkRules' => false]);
      }

      $collector4 = $EnvSourceCollectors->find()
        ->where(['enrollment_flow_step_id' => (int)$step4->id])
        ->first();

      if ($collector4 === null) {
        $collector4 = $EnvSourceCollectors->newEntity([
          'enrollment_flow_step_id' => (int)$step4->id,
          'external_identity_source_id' => $eisId,
          'enable_confirmation_page' => false,
        ]);
        $EnvSourceCollectors->saveOrFail($collector4, ['checkRules' => false]);
      }

      $connection->commit();

      return [
        'co_id' => $coId,
        'cou_id' => $couId,
        'pipeline_id' => $pipelineId,
        'eis_id' => $eisId,
        'env_source_id' => $envSourceData['env_source_id'],
        'enrollment_flow_id' => $flowId,
        'message_template_id' => $msgTemplateId,
        'steps' => [
          'identifier_collector' => [
            'step_id' => (int)$step1->id,
            'collector_id' => (int)$collector1->id,
          ],
          'attribute_collector' => [
            'step_id' => (int)$step2->id,
            'collector_id' => $attrCollectorId,
          ],
          'email_verifier' => [
            'step_id' => (int)$step3->id,
            'verifier_id' => (int)$emailVerifier->id,
          ],
          'env_source_collector' => [
            'step_id' => (int)$step4->id,
            'collector_id' => (int)$collector4->id,
          ],
        ],
      ];
    } catch (\Throwable $e) {
      $connection->rollback();
      throw $e;
    }
  }

  /**
   * Cached helper to ensure EnvSource pipeline is installed for tests.
   */
  public static function ensureEnvSourceInstalled(
    string $coName = 'TestCO',
    string $description = 'Sign up'
  ): array {
    $cacheKey = $coName . '|' . $description;

    if (isset(self::$installedCache[$cacheKey])) {
      return self::$installedCache[$cacheKey];
    }

    $result = self::createPipelineAndEnvSource($coName, $description);
    self::$installedCache[$cacheKey] = $result;

    return $result;
  }
}
