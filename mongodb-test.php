<?php
declare(strict_types=1);

require_once __DIR__ . '/config/mongodb.php';

try {
    $mongoDatabase->command(['ping' => 1])->toArray();
    http_response_code(200);
    echo 'MongoDB authentication successful.';
} catch (Throwable $e) {
    http_response_code(500);
    echo 'MongoDB authentication failed.';
}
