<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\ApiAuthController;
use App\BoardColumnController;
use App\BoardColumnRepository;
use App\BoardController;
use App\BoardRepository;
use App\CardController;
use App\CardRepository;
use App\FrontendController;
use App\HomeController;
use App\Log;
use App\NoteController;
use App\Request;
use App\Response;
use App\Router;
use App\SessionController;
use App\AuthService;
use App\UserRepository;

$request = Request::fromGlobals();
$auth = new AuthService(new UserRepository());
$frontend = new FrontendController($auth);
$apiAuth = new ApiAuthController($auth);
$boards = new BoardRepository();
$columns = new BoardColumnRepository();
$cards = new CardRepository();
$boardController = new BoardController($auth, $boards, $columns, $cards);
$columnController = new BoardColumnController($auth, $boards, $columns);
$cardController = new CardController($auth, $columns, $cards);

$router = (new Router())
    ->add('GET', '/', new HomeController($auth))
    ->add('POST', '/notes', new NoteController())
    ->add('GET', '/session', new SessionController())
    ->add('POST', '/session', new SessionController())
    ->add('GET', '/register', $frontend)
    ->add('POST', '/register', $frontend)
    ->add('GET', '/login', $frontend)
    ->add('POST', '/login', $frontend)
    ->add('POST', '/logout', $frontend)
    ->add('GET', '/api/auth/csrf', $apiAuth)
    ->add('GET', '/api/auth/me', $apiAuth)
    ->add('POST', '/api/auth/register', $apiAuth)
    ->add('POST', '/api/auth/login', $apiAuth)
    ->add('POST', '/api/auth/logout', $apiAuth)
    ->add('GET', '/api/boards', $boardController)
    ->add('POST', '/api/boards', $boardController)
    ->add('GET', '/api/boards/{boardId}', $boardController)
    ->add('PATCH', '/api/boards/{boardId}', $boardController)
    ->add('PUT', '/api/boards/{boardId}', $boardController)
    ->add('DELETE', '/api/boards/{boardId}', $boardController)
    ->add('GET', '/api/boards/{boardId}/columns', $columnController)
    ->add('POST', '/api/boards/{boardId}/columns', $columnController)
    ->add('GET', '/api/columns/{columnId}', $columnController)
    ->add('PATCH', '/api/columns/{columnId}', $columnController)
    ->add('PUT', '/api/columns/{columnId}', $columnController)
    ->add('DELETE', '/api/columns/{columnId}', $columnController)
    ->add('GET', '/api/columns/{columnId}/cards', $cardController)
    ->add('POST', '/api/columns/{columnId}/cards', $cardController)
    ->add('GET', '/api/cards/{cardId}', $cardController)
    ->add('PATCH', '/api/cards/{cardId}', $cardController)
    ->add('PUT', '/api/cards/{cardId}', $cardController)
    ->add('DELETE', '/api/cards/{cardId}', $cardController);

$isApi = $request->path === '/api' || str_starts_with($request->path, '/api/');
try {
    $router->dispatch($request)->send();
} catch (\JsonException) {
    $response = $isApi
        ? Response::json(['error' => ['code' => 'INVALID_JSON', 'message' => 'Тело запроса должно быть корректным JSON-объектом.']], 400)
        : new Response('Некорректное тело запроса', 400, ['Content-Type' => 'text/plain; charset=utf-8']);
    $response->send();
} catch (\Throwable $e) {
    Log::error('request failed', ['exception' => $e::class]);
    $response = $isApi
        ? Response::json(['error' => ['code' => 'INTERNAL_SERVER_ERROR', 'message' => 'Внутренняя ошибка сервера.']], 500)
        : new Response('Внутренняя ошибка сервера', 500, ['Content-Type' => 'text/plain; charset=utf-8']);
    $response->send();
}
