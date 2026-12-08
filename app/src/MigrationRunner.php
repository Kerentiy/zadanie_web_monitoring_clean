<?php

declare(strict_types=1);

namespace App;

use PDO;
use RuntimeException;
use Throwable;

final class MigrationRunner
{
    private const LOCK_NAME = 'trello-app-schema-migrations';

    /** @return list<string> names of migrations applied by this invocation */
    public function migrate(): array
    {
        $pdo = Database::connect();
        $pdo->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS app_schema_migrations (
                migration varchar(255) PRIMARY KEY,
                applied_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);

        $lock = $pdo->prepare('SELECT pg_advisory_lock(hashtext(:name))');
        $lock->execute(['name' => self::LOCK_NAME]);

        try {
            $directory = dirname(__DIR__) . '/database/migrations';
            $files = glob($directory . '/*.sql') ?: [];
            sort($files, SORT_STRING);

            $applied = $pdo->query('SELECT migration FROM app_schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
            $alreadyApplied = array_fill_keys(array_map('strval', $applied), true);
            $newlyApplied = [];

            foreach ($files as $file) {
                $name = basename($file);
                if (preg_match('/^\d{14}_[a-z0-9_]+\.sql$/D', $name) !== 1) {
                    throw new RuntimeException('Invalid migration filename: ' . $name);
                }
                if (isset($alreadyApplied[$name])) {
                    continue;
                }

                $sql = file_get_contents($file);
                if ($sql === false || trim($sql) === '') {
                    throw new RuntimeException('Migration is empty or unreadable: ' . $name);
                }

                $pdo->beginTransaction();
                try {
                    $pdo->exec($sql);
                    $record = $pdo->prepare('INSERT INTO app_schema_migrations (migration) VALUES (:migration)');
                    $record->execute(['migration' => $name]);
                    $pdo->commit();
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw new RuntimeException('Migration failed: ' . $name, 0, $e);
                }

                $newlyApplied[] = $name;
                $alreadyApplied[$name] = true;
            }

            return $newlyApplied;
        } finally {
            $unlock = $pdo->prepare('SELECT pg_advisory_unlock(hashtext(:name))');
            $unlock->execute(['name' => self::LOCK_NAME]);
        }
    }
}
