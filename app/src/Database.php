<?php

declare(strict_types=1);

namespace App;

use PDO;

final class Database
{
    private static ?PDO $connection = null;

    public static function connect(): PDO
    {
        if (self::$connection !== null) {
            return self::$connection;
        }

        $encrypted = EncryptedConfig::databaseSettings() ?? [];
        $host = $encrypted['host'] ?? (getenv('DB_HOST') ?: 'postgres');
        $port = $encrypted['port'] ?? (getenv('DB_PORT') ?: '5432');
        $name = $encrypted['name'] ?? (getenv('DB_NAME') ?: 'app');
        $user = $encrypted['user'] ?? (getenv('DB_USER') ?: 'app');
        $password = $encrypted['password'] ?? (getenv('DB_PASSWORD') ?: '');

        $dsn = sprintf('pgsql:host=%s;port=%s;dbname=%s', $host, $port, $name);

        // application_name видно в pg_stat_activity и в логах PostgreSQL (%a в log_line_prefix).
        // Кладём туда request_id от nginx: медленный запрос из slow-log сразу связывается
        // с конкретным HTTP-запросом. Имя ограничено 63 символами — id nginx укладывается.
        $requestId = Log::requestId();
        if ($requestId !== '' && preg_match('/^[A-Za-z0-9-]{1,63}$/', $requestId) === 1) {
            $dsn .= ';application_name=' . $requestId;
        }

        self::$connection = new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // Не ждём дольше 3 секунд, если БД недоступна.
            PDO::ATTR_TIMEOUT => 3,
        ]);

        return self::$connection;
    }

    /** Replace the connection in isolated tests; production code should use connect(). */
    public static function setConnectionForTests(PDO $connection): void
    {
        self::$connection = $connection;
        Orm::setConnection($connection);
    }

    /** Clear the request-local connection between isolated tests. */
    public static function resetConnectionForTests(): void
    {
        self::$connection = null;
        Orm::resetForTests();
    }
}
