<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\EncryptedConfig;

$action = $argv[1] ?? '';
if ($action !== 'encrypt-db') {
    fwrite(STDERR, "Usage: php bin/config.php encrypt-db\n");
    exit(2);
}

$key = getenv('APP_CONFIG_KEY') ?: '';
if ($key === '') {
    fwrite(STDERR, "APP_CONFIG_KEY is empty. Run make init and keep the generated key private.\n");
    exit(2);
}

$configuration = [
    'database' => [
        'host' => getenv('DB_HOST') ?: 'postgres',
        'port' => (int) (getenv('DB_PORT') ?: 5432),
        'name' => getenv('DB_NAME') ?: 'app',
        'user' => getenv('DB_USER') ?: 'app',
        'password' => getenv('DB_PASSWORD') ?: '',
    ],
];
$path = dirname(__DIR__) . '/config/database.enc';

try {
    EncryptedConfig::writeFile($path, $configuration, $key);
    fwrite(STDOUT, "Encrypted database configuration saved with owner-only permissions.\n");
} catch (\Throwable $e) {
    fwrite(STDERR, "Unable to encrypt database configuration.\n");
    exit(1);
}
