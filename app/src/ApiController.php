<?php

declare(strict_types=1);

namespace App;

use DateTimeImmutable;
use PDOException;
use Throwable;

abstract class ApiController extends AbstractController
{
    public function __construct(protected readonly AuthService $auth) {}

    /** @param array<string, mixed> $data @param array<string, string> $headers */
    protected function data(array $data, int $status = 200, array $headers = []): Response
    {
        return Response::json(['data' => $data], $status, $headers);
    }

    /** @param array<string, string> $errors */
    protected function error(string $code, string $message, int $status, array $errors = []): Response
    {
        $problem = ['code' => $code, 'message' => $message];
        if ($errors !== []) {
            $problem['details'] = $errors;
        }
        return Response::json(['error' => $problem], $status);
    }

    protected function noContent(): Response
    {
        return new Response('', 204, ['Cache-Control' => 'no-store']);
    }

    /** @return array{id: int|string, email: string}|Response */
    protected function requireUser(): array|Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return $this->error('AUTHENTICATION_REQUIRED', 'Требуется авторизация.', 401);
        }

        $user['id'] = (int) $user['id'];
        return $user;
    }

    /** @param array<string, mixed> $payload */
    protected function csrfFailure(Request $request, array $payload = []): ?Response
    {
        $candidate = $request->header('X-CSRF-Token') ?? ($payload['_csrf_token'] ?? null);
        if ($this->auth->hasValidCsrfToken($candidate)) {
            return null;
        }

        return $this->error('CSRF_TOKEN_INVALID', 'CSRF-токен отсутствует или устарел.', 419);
    }

    protected function payload(Request $request): array
    {
        return $request->input();
    }

    /** @param list<string> $allowed @param array<string, mixed> $payload @return array<string, string> */
    protected function unknownFields(array $payload, array $allowed): array
    {
        $errors = [];
        foreach ($payload as $field => $_value) {
            if (!in_array((string) $field, $allowed, true) && $field !== '_csrf_token') {
                $errors[(string) $field] = 'Неизвестное поле.';
            }
        }
        return $errors;
    }

    /** @param array<string, mixed> $payload @param array<string, string> $errors */
    protected function requiredString(
        array $payload,
        string $field,
        int $minimum,
        int $maximum,
        array &$errors,
    ): ?string {
        $value = $payload[$field] ?? null;
        $error = (new RequiredValidator())->validate($field, $value);
        if ($error !== null) {
            $errors[$field] = $error;
            return null;
        }

        $value = trim($value);
        $error = (new StringLengthValidator($minimum, $maximum))->validate($field, $value);
        if ($error !== null) {
            $errors[$field] = $error;
            return null;
        }

        return $value;
    }

    /** @param array<string, mixed> $payload @param array<string, string> $errors */
    protected function optionalString(
        array $payload,
        string $field,
        int $maximum,
        array &$errors,
        bool $nullable = true,
    ): ?string {
        if (!array_key_exists($field, $payload)) {
            return null;
        }
        if ($payload[$field] === null && $nullable) {
            return null;
        }
        if (!is_string($payload[$field])) {
            $errors[$field] = 'Значение должно быть строкой.';
            return null;
        }

        $value = trim($payload[$field]);
        $error = (new StringLengthValidator(0, $maximum))->validate($field, $value);
        if ($error !== null) {
            $errors[$field] = $error;
            return null;
        }
        return $value;
    }

    /** @param array<string, mixed> $payload @param array<string, string> $errors */
    protected function optionalInteger(
        array $payload,
        string $field,
        int $minimum,
        int $maximum,
        array &$errors,
    ): ?int {
        if (!array_key_exists($field, $payload)) {
            return null;
        }
        $value = $payload[$field];
        if (is_string($value) && preg_match('/^[0-9]+$/D', $value) === 1) {
            $value = filter_var($value, FILTER_VALIDATE_INT);
        }
        if (!is_int($value) || $value < $minimum || $value > $maximum) {
            $errors[$field] = sprintf('Значение должно быть целым числом от %d до %d.', $minimum, $maximum);
            return null;
        }
        return $value;
    }

    /** @param array<string, mixed> $payload @param array<string, string> $errors */
    protected function optionalDateTime(array $payload, string $field, array &$errors): ?string
    {
        if (!array_key_exists($field, $payload)) {
            return null;
        }
        $value = $payload[$field];
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value)
            || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/D', $value) !== 1) {
            $errors[$field] = 'Укажите дату в формате ISO 8601, например 2026-12-08T12:30:00Z.';
            return null;
        }

        try {
            $date = new DateTimeImmutable($value);
            if ($date->format('Y-m-d\\TH:i:s') !== substr($value, 0, 19)) {
                $errors[$field] = 'Укажите корректную дату и время.';
                return null;
            }
            return $date->format(DATE_ATOM);
        } catch (Throwable) {
            $errors[$field] = 'Укажите корректную дату и время.';
            return null;
        }
    }

    protected function runSafely(string $operation, callable $handler): Response
    {
        try {
            return $handler();
        } catch (PDOException $e) {
            Log::error('API database operation failed', [
                'operation' => $operation,
                'exception' => $e::class,
            ]);
            return $this->error('SERVICE_UNAVAILABLE', 'Сервис временно недоступен.', 503);
        }
    }

    /** @param array<string, string> $errors */
    protected function validationError(array $errors): Response
    {
        return $this->error('VALIDATION_FAILED', 'Проверьте введённые данные.', 422, $errors);
    }

    protected function notFound(string $resource): Response
    {
        return $this->error('NOT_FOUND', $resource . ' не найден(а).', 404);
    }
}
