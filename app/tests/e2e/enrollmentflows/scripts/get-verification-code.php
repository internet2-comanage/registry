<?php
declare(strict_types=1);

/**
 * Helper CLI script to retrieve a pending verification code for the current petition.
 * Usage: php get-verification-code.php petition_id
 */

$bootstrapFile = __DIR__ . DIRECTORY_SEPARATOR . 'runtime-bootstrap.php';
if (!file_exists($bootstrapFile)) {
    fwrite(STDERR, "Cannot locate test bootstrap at {$bootstrapFile}\n");
    exit(1);
}

use Cake\ORM\TableRegistry;

$petitionId = filter_var($argv[1] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$petitionId) {
    fwrite(STDERR, "A positive petition ID is required\n");
    exit(1);
}

try {
    require_once $bootstrapFile;
    $Verifications = TableRegistry::getTableLocator()->get('Verifications');

    $query = $Verifications->find()
        ->where(['petition_id' => $petitionId, 'verification_time IS' => null])
        ->whereNotNull('code')
        ->orderByDesc('id');

    $verification = $query->first();

    if ($verification && !empty($verification->code)) {
        echo trim((string)$verification->code);
        exit(0);
    }

    fwrite(STDERR, "No verification code found\n");
    exit(1);
} catch (\Throwable $e) {
    fwrite(STDERR, "Error fetching verification code: " . $e->getMessage() . "\n");
    exit(1);
}
