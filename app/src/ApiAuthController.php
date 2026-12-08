<?php

declare(strict_types=1);

namespace App;

final class ApiAuthController extends ApiController
{
    public function __invoke(Request $request): Response
    {
        return $this->runSafely('auth', function () use ($request): Response {
            if ($request->method === 'GET' && $request->path === '/api/auth/csrf') {
                return $this->data(['csrf_token' => $this->auth->csrfToken()]);
            }

            if ($request->method === 'GET' && $request->path === '/api/auth/me') {
                $user = $this->auth->currentUser();
                if ($user === null) {
                    return $this->error('AUTHENTICATION_REQUIRED', 'Требуется авторизация.', 401);
                }
                $user['id'] = (int) $user['id'];
                return $this->data(['user' => $user]);
            }

            $payload = $this->payload($request);
            if (($csrfError = $this->csrfFailure($request, $payload)) !== null) {
                return $csrfError;
            }

            $result = match ([$request->method, $request->path]) {
                ['POST', '/api/auth/register'] => (new RegisterUserRequest($request, $this->auth))->run(),
                ['POST', '/api/auth/login'] => (new LoginUserRequest($request, $this->auth))->run(),
                ['POST', '/api/auth/logout'] => (new LogoutUserRequest($request, $this->auth))->run(),
                default => null,
            };

            if ($result === null) {
                return $this->error('NOT_FOUND', 'API route not found.', 404);
            }
            if (!$result->success) {
                if (isset($result->errors['_csrf_token'])) {
                    return $this->error('CSRF_TOKEN_INVALID', 'CSRF-токен отсутствует или устарел.', 419);
                }
                $code = match ($result->status) {
                    401 => 'INVALID_CREDENTIALS',
                    409 => 'EMAIL_ALREADY_REGISTERED',
                    default => 'VALIDATION_FAILED',
                };
                return $this->error($code, $result->message, $result->status, $result->errors);
            }

            if ($request->path === '/api/auth/logout') {
                return $this->noContent();
            }

            $user = $this->auth->currentUser();
            if ($user !== null) {
                $user['id'] = (int) $user['id'];
            }
            return $this->data(
                ['user' => $user, 'csrf_token' => $this->auth->csrfToken()],
                $request->path === '/api/auth/register' ? 201 : 200,
            );
        });
    }
}
