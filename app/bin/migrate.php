<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Log;
use App\MigrationRunner;

try {
    $applied = (new MigrationRunner())->migrate();
    if ($applied === []) {
        fwrite(STDOUT, "Migrations are up to date.\n");
        exit(0);
    }

    foreach ($applied as $migration) {
        fwrite(STDOUT, 'Applied ' . $migration . "\n");
    }
    exit(0);
} catch (\Throwable $e) {
    Log::error('database migration failed', ['exception' => $e::class]);
    fwrite(STDERR, "Migration failed; see application logs.\n");
    exit(1);
}
