<?php

declare(strict_types=1);

namespace App;

use PDO;
use RuntimeException;

/** Shared Idiorm entry point. Raw SQL remains available for PostgreSQL-only locks and sessions. */
final class Orm
{
    private static bool $configured = false;

    public static function table(string $table): \ORM
    {
        if (!preg_match('/^[a-z][a-z0-9_]*$/D', $table)) {
            throw new RuntimeException('Invalid ORM table name.');
        }

        if (!self::$configured) {
            self::setConnection(Database::connect());
        }

        return \ORM::for_table($table);
    }

    /** Set the one request-local PDO connection shared by PDO and Idiorm. */
    public static function setConnection(PDO $connection): void
    {
        \ORM::set_db($connection);
        self::$configured = true;
    }

    /** Reset Idiorm's static state between isolated tests. */
    public static function resetForTests(): void
    {
        \ORM::reset_db();
        \ORM::reset_config();
        self::$configured = false;
    }
}
