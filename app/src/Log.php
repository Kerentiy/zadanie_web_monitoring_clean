<?php

declare(strict_types=1);

namespace App;

use Monolog\Handler\StreamHandler;
use Monolog\Logger;

/** PSR-3-compatible structured application logging backed by Monolog. */
final class Log
{
    private static ?Logger $logger = null;

    public static function requestId(): string
    {
        return (string) ($_SERVER['HTTP_X_REQUEST_ID'] ?? '');
    }

    public static function info(string $message, array $context = []): void
    {
        self::write('info', $message, $context);
    }

    public static function error(string $message, array $context = []): void
    {
        self::write('error', $message, $context);
    }

    /** @param array<string, mixed> $context */
    private static function write(string $level, string $message, array $context): void
    {
        // Context cannot override correlation fields supplied by the HTTP request.
        $context = [
            'request_id' => self::requestId(),
            'route' => (string) ($_SERVER['SCRIPT_NAME'] ?? ''),
        ] + $context;

        self::logger()->log($level, $message, $context);
    }

    private static function logger(): Logger
    {
        if (self::$logger === null) {
            $handler = new StreamHandler('php://stderr', Logger::DEBUG);
            $handler->setFormatter(new StructuredJsonFormatter());
            self::$logger = new Logger('app', [$handler]);
        }

        return self::$logger;
    }
}
