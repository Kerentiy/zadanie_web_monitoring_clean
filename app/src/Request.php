<?php

declare(strict_types=1);

namespace App;

use JsonException;
use stdClass;

/** Immutable HTTP request with small helpers for form and JSON payloads. */
final class Request
{
    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, string> $headers
     * @param array<string, string> $routeParams
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $post = [],
        public readonly array $headers = [],
        public readonly string $rawBody = '',
        public readonly array $routeParams = [],
    ) {}

    public static function fromGlobals(): self
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH);
        $path = is_string($path) ? rawurldecode($path) : '/';
        $path = rtrim($path, '/') ?: '/';

        $contentType = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
        $isJson = $contentType === 'application/json' || str_ends_with($contentType, '+json');
        $rawBody = $isJson ? (string) file_get_contents('php://input') : '';

        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            $path,
            $_GET,
            $_POST,
            self::headersFromGlobals(),
            $rawBody,
        );
    }

    /** @return array<string, mixed> */
    public function input(): array
    {
        $contentType = strtolower(trim(explode(';', $this->header('Content-Type') ?? '')[0]));
        $isJson = $contentType === 'application/json' || str_ends_with($contentType, '+json');

        if (!$isJson || trim($this->rawBody) === '') {
            return $this->post;
        }

        $decoded = json_decode($this->rawBody, false, 512, JSON_THROW_ON_ERROR);
        if (!$decoded instanceof stdClass) {
            throw new JsonException('A JSON request body must be an object.');
        }

        return get_object_vars($decoded);
    }

    public function header(string $name): ?string
    {
        foreach ($this->headers as $headerName => $value) {
            if (strcasecmp($headerName, $name) === 0) {
                return $value;
            }
        }

        return null;
    }

    /** @param array<string, string> $routeParams */
    public function withRouteParams(array $routeParams): self
    {
        return new self(
            $this->method,
            $this->path,
            $this->query,
            $this->post,
            $this->headers,
            $this->rawBody,
            $routeParams,
        );
    }

    /** @return array<string, string> */
    private static function headersFromGlobals(): array
    {
        $headers = [];
        if (function_exists('getallheaders')) {
            foreach (getallheaders() ?: [] as $name => $value) {
                if (is_string($name) && is_scalar($value)) {
                    $headers[$name] = (string) $value;
                }
            }
        }

        foreach ($_SERVER as $name => $value) {
            if (!is_string($value)) {
                continue;
            }
            if (str_starts_with($name, 'HTTP_')) {
                $headerName = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($name, 5)))));
                $headers[$headerName] = $value;
            } elseif (in_array($name, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
                $headers[str_replace('_', '-', ucwords(strtolower($name), '_'))] = $value;
            }
        }

        return $headers;
    }
}
