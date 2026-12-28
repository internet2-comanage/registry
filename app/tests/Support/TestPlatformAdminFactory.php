<?php
declare(strict_types=1);

namespace App\Test\Support;

use App\Lib\Enum\SuspendableStatusEnum;
use Cake\ORM\TableRegistry;

final class TestPlatformAdminFactory
{
  /**
   * Ensure the COmanage CO and a Platform Administrator account exist.
   *
   * @param string $username Login username / network identifier
   * @param string $givenName Admin given name
   * @param string $familyName Admin family name
   * @return array{
   *   co_id: int,
   *   person_id: int,
   *   username: string,
   *   admin_group_id: int
   * }
   */
  public static function ensurePlatformAdminExists(
    string $username = 'admin',
    string $givenName = 'Admin',
    string $familyName = 'User'
  ): array {
    /** @var \App\Model\Table\CosTable $Cos */
    $Cos = TableRegistry::getTableLocator()->get('Cos');

    $comanageCO = $Cos->find('COmanageCO')->first();
    if ($comanageCO === null) {
      $coId = $Cos->setupCOmanageCO();
      if ($coId === null) {
        throw new \RuntimeException('Failed to setup COmanage CO');
      }
      $comanageCO = $Cos->get($coId);
    }

    $coId = (int)$comanageCO->id;

    /** @var \App\Model\Entity\Group $adminGroup */
    $adminGroup = $Cos->Groups->find('adminGroup', co_id: $coId)->firstOrFail();

    /** @var \App\Model\Table\IdentifiersTable $Identifiers */
    $Identifiers = TableRegistry::getTableLocator()->get('Identifiers');

    $existingIdentifier = $Identifiers->find()
      ->contain(['People'])
      ->where([
        'Identifiers.identifier' => $username,
        'Identifiers.login' => true,
        'People.co_id' => $coId,
      ])
      ->first();

    if ($existingIdentifier !== null) {
      return [
        'co_id' => $coId,
        'person_id' => (int)$existingIdentifier->person_id,
        'username' => $username,
        'admin_group_id' => (int)$adminGroup->id,
      ];
    }

    // Set current CO ID on related models for validation contexts
    $Cos->People->Names->setCurCoId($coId);
    $Cos->People->Identifiers->setCurCoId($coId);
    $Cos->People->PersonRoles->setCurCoId($coId);
    $Cos->People->GroupMembers->setCurCoId($coId);

    $person = $Cos->People->newEntity([
      'co_id' => $coId,
      'status' => SuspendableStatusEnum::Active,
    ], ['validate' => false, 'skipNormalization' => true]);

    $officialNameTypeId = $Cos->Types->getTypeId(
      coId: $coId,
      attribute: 'Names.type',
      value: 'official'
    );

    $networkIdTypeId = $Cos->Types->getTypeId(
      coId: $coId,
      attribute: 'Identifiers.type',
      value: 'network'
    );

    $staffAffiliationTypeId = $Cos->Types->getTypeId(
      coId: $coId,
      attribute: 'PersonRoles.affiliation_type',
      value: 'staff'
    );

    $person->names = [
      $Cos->People->Names->newEntity([
        'type_id' => $officialNameTypeId,
        'given' => $givenName,
        'family' => $familyName,
        'primary_name' => true,
      ], ['validate' => false, 'skipNormalization' => true]),
    ];

    $person->identifiers = [
      $Cos->People->Identifiers->newEntity([
        'type_id' => $networkIdTypeId,
        'identifier' => $username,
        'login' => true,
        'status' => SuspendableStatusEnum::Active,
      ], ['validate' => false, 'skipNormalization' => true]),
    ];

    $person->person_roles = [
      $Cos->People->PersonRoles->newEntity([
        'affiliation_type_id' => $staffAffiliationTypeId,
        'title' => 'Platform Administrator',
        'status' => SuspendableStatusEnum::Active,
      ], ['validate' => false, 'skipNormalization' => true]),
    ];

    $groupMembers = [
      $Cos->People->GroupMembers->newEntity(
        ['group_id' => (int)$adminGroup->id],
        ['validate' => false, 'skipNormalization' => true]
      ),
    ];

    if (!empty($adminGroup->owners_group_id)) {
      $groupMembers[] = $Cos->People->GroupMembers->newEntity(
        ['group_id' => (int)$adminGroup->owners_group_id],
        ['validate' => false, 'skipNormalization' => true]
      );
    }

    $person->group_members = $groupMembers;

    $Cos->People->saveOrFail($person, ['checkRules' => false]);

    return [
      'co_id' => $coId,
      'person_id' => (int)$person->id,
      'username' => $username,
      'admin_group_id' => (int)$adminGroup->id,
    ];
  }
}
