<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Database;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$checks = [
    'php' => 'ok',
    'database' => 'fail',
    'schema' => 'fail',
];
$httpStatus = 200;

try {
    $pdo = Database::connect();
    $pdo->query('SELECT 1');
    $checks['database'] = 'ok';

    $requiredTables = [
        'app_users',
        'app_sessions',
        'app_cron_status',
        'app_schema_migrations',
        'boards',
        'board_columns',
        'cards',
    ];
    $tableCheck = $pdo->prepare('SELECT to_regclass(:table_name) IS NOT NULL');
    $schemaReady = true;
    foreach ($requiredTables as $table) {
        $tableCheck->execute(['table_name' => 'public.' . $table]);
        $present = $tableCheck->fetchColumn();
        if (!in_array($present, [true, 1, '1', 't'], true)) {
            $schemaReady = false;
            break;
        }
    }
    $checks['schema'] = $schemaReady ? 'ok' : 'fail';
    if (!$schemaReady) {
        $httpStatus = 503;
    }
} catch (\Throwable $e) {
    $checks['database'] = 'fail';
    $httpStatus = 503;
}

http_response_code($httpStatus);
echo json_encode([
    'status' => $httpStatus === 200 ? 'ok' : 'fail',
    'checks' => $checks,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
