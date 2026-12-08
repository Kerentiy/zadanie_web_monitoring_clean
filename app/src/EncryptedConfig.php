<?php

declare(strict_types=1);

namespace App;

use JsonException;
use RuntimeException;

/** Sodium secretbox wrapper for small application configuration files. */
final class EncryptedConfig
{
    /** @param array<string, mixed> $configuration */
    public static function encrypt(array $configuration, string $key): string
    {
        $keyBytes = self::keyBytes($key);
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plaintext = json_encode($configuration, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $ciphertext = sodium_crypto_secretbox($plaintext, $nonce, $keyBytes);

        return 'v1:' . base64_encode($nonce) . ':' . base64_encode($ciphertext) . "\n";
    }

    /** @return array<string, mixed> */
    public static function decrypt(string $encrypted, string $key): array
    {
        $parts = explode(':', trim($encrypted), 3);
        if (count($parts) !== 3 || $parts[0] !== 'v1') {
            throw new RuntimeException('Encrypted config has an unsupported format.');
        }

        $nonce = base64_decode($parts[1], true);
        $ciphertext = base64_decode($parts[2], true);
        if ($nonce === false || strlen($nonce) !== SODIUM_CRYPTO_SECRETBOX_NONCEBYTES || $ciphertext === false) {
            throw new RuntimeException('Encrypted config is malformed.');
        }

        $plaintext = sodium_crypto_secretbox_open($ciphertext, $nonce, self::keyBytes($key));
        if ($plaintext === false) {
            throw new RuntimeException('Unable to decrypt config; check APP_CONFIG_KEY.');
        }

        try {
            $configuration = json_decode($plaintext, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException('Decrypted config is not valid JSON.', 0, $e);
        }
        if (!is_array($configuration) || array_is_list($configuration)) {
            throw new RuntimeException('Decrypted config must be a JSON object.');
        }

        return $configuration;
    }

    /** @return array<string, mixed>|null */
    public static function databaseSettings(): ?array
    {
        $path = getenv('APP_DATABASE_CONFIG_FILE') ?: dirname(__DIR__) . '/config/database.enc';
        if (!is_file($path)) {
            if (getenv('APP_CONFIG_REQUIRED') === '1') {
                throw new RuntimeException('Encrypted database config is required but was not found.');
            }
            return null;
        }

        $key = getenv('APP_CONFIG_KEY') ?: '';
        if ($key === '') {
            throw new RuntimeException('APP_CONFIG_KEY is required when an encrypted database config exists.');
        }
        $encrypted = file_get_contents($path);
        if ($encrypted === false) {
            throw new RuntimeException('Unable to read encrypted database config.');
        }

        $configuration = self::decrypt($encrypted, $key);
        $database = $configuration['database'] ?? null;
        if (!is_array($database)) {
            throw new RuntimeException('Encrypted config must contain a database object.');
        }

        foreach (['host', 'name', 'user', 'password'] as $name) {
            if (!isset($database[$name]) && $name !== 'password') {
                throw new RuntimeException('Encrypted database config is missing a valid ' . $name . ' value.');
            }
            if (!is_string($database[$name] ?? null)
                || ($name !== 'password' && trim((string) $database[$name]) === '')) {
                throw new RuntimeException('Encrypted database config is missing a valid ' . $name . ' value.');
            }
        }
        $port = $database['port'] ?? null;
        if ((!is_int($port) && !(is_string($port) && ctype_digit($port)))
            || (int) $port < 1 || (int) $port > 65535) {
            throw new RuntimeException('Encrypted database config contains an invalid port.');
        }

        return [
            'host' => (string) $database['host'],
            'port' => (string) (int) $database['port'],
            'name' => (string) $database['name'],
            'user' => (string) $database['user'],
            'password' => (string) $database['password'],
        ];
    }

    /** @param array<string, mixed> $configuration */
    public static function writeFile(string $path, array $configuration, string $key): void
    {
        $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create encrypted config directory.');
        }

        $temporaryPath = $path . '.tmp.' . bin2hex(random_bytes(6));
        $bytes = file_put_contents($temporaryPath, self::encrypt($configuration, $key), LOCK_EX);
        if ($bytes === false || !chmod($temporaryPath, 0600) || !rename($temporaryPath, $path)) {
            @unlink($temporaryPath);
            throw new RuntimeException('Unable to write encrypted config file.');
        }
    }

    private static function keyBytes(string $key): string
    {
        if (str_starts_with($key, 'base64:')) {
            $key = substr($key, 7);
        }
        $decoded = base64_decode($key, true);
        if ($decoded === false || strlen($decoded) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('APP_CONFIG_KEY must be a base64-encoded 32-byte key.');
        }
        return $decoded;
    }
}
