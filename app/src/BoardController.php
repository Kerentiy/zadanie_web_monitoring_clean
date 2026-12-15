<?php

declare(strict_types=1);

namespace App;

final class BoardController extends ApiController
{
    private readonly WebhookNotifier $webhooks;

    public function __construct(
        AuthService $auth,
        private readonly BoardRepository $boards,
        private readonly BoardColumnRepository $columns,
        private readonly CardRepository $cards,
        ?WebhookNotifier $webhooks = null,
    ) {
        parent::__construct($auth);
        $this->webhooks = $webhooks ?? new WebhookNotifier();
    }

    public function __invoke(Request $request): Response
    {
        return $this->runSafely('boards', function () use ($request): Response {
            $user = $this->requireUser();
            if ($user instanceof Response) {
                return $user;
            }
            $ownerId = (int) $user['id'];
            $boardId = isset($request->routeParams['boardId']) ? (int) $request->routeParams['boardId'] : null;

            $payload = [];
            if (in_array($request->method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                $payload = $this->payload($request);
                if (($csrfError = $this->csrfFailure($request, $payload)) !== null) {
                    return $csrfError;
                }
            }

            if ($boardId === null) {
                if ($request->method === 'GET') {
                    return $this->data([
                        'boards' => array_map(static fn ($board): array => $board->toArray(), $this->boards->allForUser($ownerId)),
                    ]);
                }
                if ($request->method === 'POST') {
                    return $this->create($payload, $ownerId);
                }
                return $this->error('METHOD_NOT_ALLOWED', 'Этот метод не поддерживается.', 405);
            }

            return match ($request->method) {
                'GET' => $this->show($boardId, $ownerId),
                'PATCH', 'PUT' => $this->update($boardId, $ownerId, $payload),
                'DELETE' => $this->delete($boardId, $ownerId),
                default => $this->error('METHOD_NOT_ALLOWED', 'Этот метод не поддерживается.', 405),
            };
        });
    }

    /** @param array<string, mixed> $payload */
    private function create(array $payload, int $ownerId): Response
    {
        $errors = $this->unknownFields($payload, ['name', 'description', '_csrf_token']);
        $name = $this->requiredString($payload, 'name', 1, 120, $errors);
        $description = $this->optionalString($payload, 'description', 4000, $errors);
        if ($errors !== []) {
            return $this->validationError($errors);
        }

        $board = $this->boards->create($ownerId, (string) $name, $description);
        $this->webhooks->emit('board.created', $board->toArray());
        return $this->data(['board' => $board->toArray()], 201, ['Location' => '/api/boards/' . $board->id]);
    }

    private function show(int $boardId, int $ownerId): Response
    {
        $board = $this->boards->findForUser($boardId, $ownerId);
        if ($board === null) {
            return $this->notFound('Доска');
        }

        $data = $board->toArray();
        $columns = [];
        foreach ($this->columns->allForBoard($boardId, $ownerId) as $column) {
            $columnData = $column->toArray();
            $columnData['cards'] = array_map(
                static fn ($card): array => $card->toArray(),
                $this->cards->allForColumn($column->id, $ownerId),
            );
            $columns[] = $columnData;
        }
        $data['columns'] = $columns;

        return $this->data(['board' => $data]);
    }

    /** @param array<string, mixed> $payload */
    private function update(int $boardId, int $ownerId, array $payload): Response
    {
        $errors = $this->unknownFields($payload, ['name', 'description', '_csrf_token']);
        if (!array_key_exists('name', $payload) && !array_key_exists('description', $payload)) {
            $errors['request'] = 'Укажите хотя бы одно поле для изменения.';
        }

        $changes = [];
        if (array_key_exists('name', $payload)) {
            $name = $this->requiredString($payload, 'name', 1, 120, $errors);
            if ($name !== null) {
                $changes['name'] = $name;
            }
        }
        if (array_key_exists('description', $payload)) {
            $changes['description'] = $this->optionalString($payload, 'description', 4000, $errors);
        }
        if ($errors !== []) {
            return $this->validationError($errors);
        }

        $board = $this->boards->updateForUser($boardId, $ownerId, $changes);
        if ($board === null) {
            return $this->notFound('Доска');
        }

        $this->webhooks->emit('board.updated', $board->toArray());
        return $this->data(['board' => $board->toArray()]);
    }

    private function delete(int $boardId, int $ownerId): Response
    {
        if (!$this->boards->deleteForUser($boardId, $ownerId)) {
            return $this->notFound('Доска');
        }

        $this->webhooks->emit('board.deleted', ['id' => $boardId]);
        return $this->noContent();
    }
}
