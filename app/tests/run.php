<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\AbstractController;
use App\EncryptedConfig;
use App\EmailValidator;
use App\Request;
use App\Response;
use App\Router;
use App\StringLengthValidator;

$passed = 0;
$failed = 0;

$test = static function (string $name, callable $body) use (&$passed, &$failed): void {
    try {
        $body();
        $passed++;
        fwrite(STDOUT, "PASS {$name}\n");
    } catch (Throwable $e) {
        $failed++;
        fwrite(STDERR, "FAIL {$name}: {$e->getMessage()}\n");
    }
};

$assertSame = static function (mixed $expected, mixed $actual, string $message = ''): void {
    if ($expected !== $actual) {
        throw new RuntimeException($message ?: sprintf('Expected %s, got %s.', var_export($expected, true), var_export($actual, true)));
    }
};

$assertTrue = static function (bool $condition, string $message = 'Expected condition to be true.'): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$test('UTF-8 string length validation counts characters', static function () use ($assertSame): void {
    $validator = new StringLengthValidator(2, 5);
    $assertSame(null, $validator->validate('name', 'доска'));
    $assertSame('Длина поля должна быть от 2 до 5 символов.', $validator->validate('name', 'я'));
});

$test('email validator rejects malformed addresses', static function () use ($assertSame): void {
    $validator = new EmailValidator();
    $assertSame(null, $validator->validate('email', 'person@example.org'));
    $assertSame('Введите корректный адрес электронной почты.', $validator->validate('email', 'not-an-email'));
});

$test('JSON request bodies and case-insensitive headers are parsed', static function () use ($assertSame): void {
    $request = new Request(
        'POST',
        '/api/boards',
        headers: ['Content-Type' => 'application/json; charset=utf-8', 'X-CSRF-Token' => 'csrf-value'],
        rawBody: '{"name":"План"}',
    );
    $assertSame(['name' => 'План'], $request->input());
    $assertSame('csrf-value', $request->header('x-csrf-token'));
});

$test('JSON parser rejects array payloads and malformed JSON', static function () use ($assertTrue): void {
    foreach (['[]', '{broken'] as $body) {
        try {
            (new Request('POST', '/api/boards', headers: ['Content-Type' => 'application/json'], rawBody: $body))->input();
            throw new RuntimeException('Expected invalid JSON to throw.');
        } catch (JsonException) {
            $assertTrue(true);
        }
    }
});

if (function_exists('sodium_crypto_secretbox')) {
    $test('encrypted config round-trips and rejects a wrong key', static function () use ($assertSame, $assertTrue): void {
        $key = base64_encode(random_bytes(32));
        $configuration = ['database' => ['host' => 'postgres', 'port' => 5432, 'password' => 'test-secret']];
        $encrypted = EncryptedConfig::encrypt($configuration, $key);
        $assertSame($configuration, EncryptedConfig::decrypt($encrypted, $key));

        try {
            EncryptedConfig::decrypt($encrypted, base64_encode(random_bytes(32)));
            throw new RuntimeException('Expected decryption with another key to fail.');
        } catch (RuntimeException $e) {
            $assertTrue(str_contains($e->getMessage(), 'Unable to decrypt'));
        }
    });
} else {
    fwrite(STDOUT, "SKIP encrypted config tests: sodium extension is unavailable.\n");
}

$test('router extracts numeric IDs and keeps metric labels bounded', static function () use ($assertSame): void {
    $controller = new class extends AbstractController {
        public function __invoke(Request $request): Response
        {
            return Response::json(['id' => $request->routeParams['boardId'] ?? null]);
        }
    };
    $router = (new Router())->add('GET', '/api/boards/{boardId}', $controller);
    $response = $router->dispatch(new Request('GET', '/api/boards/42'));
    $assertSame(200, $response->status);
    $assertSame(['id' => '42'], json_decode($response->body, true, 512, JSON_THROW_ON_ERROR));
    $assertSame('/api/boards/:id', $_SERVER['APP_METRIC_ROUTE']);
});

$test('router returns a method error and a JSON API 404', static function () use ($assertSame): void {
    $controller = new class extends AbstractController {
        public function __invoke(Request $request): Response
        {
            return new Response('ok');
        }
    };
    $router = (new Router())->add('GET', '/api/boards/{boardId}', $controller);
    $methodResponse = $router->dispatch(new Request('DELETE', '/api/boards/42'));
    $assertSame(405, $methodResponse->status);
    $assertSame('GET', $methodResponse->headers['Allow']);

    $notFound = $router->dispatch(new Request('GET', '/api/unknown'));
    $assertSame(404, $notFound->status);
    $assertSame('NOT_FOUND', json_decode($notFound->body, true, 512, JSON_THROW_ON_ERROR)['error']['code']);
});

fwrite(STDOUT, sprintf("\n%d passed, %d failed\n", $passed, $failed));
exit($failed === 0 ? 0 : 1);
