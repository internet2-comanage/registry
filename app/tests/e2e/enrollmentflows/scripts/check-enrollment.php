<?php
declare(strict_types=1);

use App\Lib\Enum\PetitionStatusEnum;
use Cake\ORM\TableRegistry;

$petitionId = filter_var($argv[1] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$petitionId) {
    fwrite(STDERR, "A positive petition ID is required\n");
    exit(1);
}

try {
    require __DIR__ . '/runtime-bootstrap.php';
    $seed = json_decode(file_get_contents(dirname(__DIR__, 2) . '/seed-data.json'), true, 512, JSON_THROW_ON_ERROR);
    $locator = TableRegistry::getTableLocator();
    $petition = $locator->get('Petitions')->get($petitionId);
    if ($petition->status !== PetitionStatusEnum::Finalized
        || (int)$petition->enrollment_flow_id !== $seed['enrollment_flow_id']
        || $petition->enrollee_identifier !== $seed['test_user']['eppn']
        || empty($petition->enrollee_person_id)) {
        throw new RuntimeException('Petition was not finalized for the seeded flow and SAML identity');
    }

    foreach ($seed['steps'] as $name => $step) {
        if (!$locator->get('PetitionStepResults')->exists([
            'petition_id' => $petitionId,
            'enrollment_flow_step_id' => $step['step_id'],
        ])) {
            throw new RuntimeException("Missing completed step: {$name}");
        }
    }

    $personId = (int)$petition->enrollee_person_id;
    $person = $locator->get('People')->get($personId);
    if ((int)$person->co_id !== $seed['co_id']
        || !$locator->get('PersonRoles')->exists(['person_id' => $personId, 'cou_id' => $seed['cou_id']])
        || !$locator->get('EmailAddresses')->exists([
            'person_id' => $personId, 'mail' => $seed['test_user']['email'], 'verified' => true,
        ])
        || !$locator->get('Identifiers')->exists([
            'person_id' => $personId, 'identifier' => $seed['test_user']['eppn'],
        ])
        || !$locator->get('Names')->exists([
            'person_id' => $personId, 'given' => $seed['test_user']['given_name'], 'family' => $seed['test_user']['family_name'],
        ])) {
        throw new RuntimeException('Provisioned identity, verified email, name, or example.vo membership does not match the seed');
    }

    echo json_encode(['petition_id' => $petitionId, 'status' => $petition->status, 'person_id' => $personId], JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
