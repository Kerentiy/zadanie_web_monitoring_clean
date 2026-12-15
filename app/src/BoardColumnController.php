<?php

declare(strict_types=1);

namespace App;

final class BoardColumnController extends ApiController
{
    private readonly WebhookNotifier $webhooks;

    public function __construct(
        AuthService $auth,
        private readonly BoardRepository $boards,
        private readonly BoardColumnRepository $columns,
        ?WebhookNotifier $webhooks = null,
    ) {
        parent::__construct($auth);
        $this->webhooks = $webhooks ?? new WebhookNotifier();
    }

    public function __invoke(Request $request): Response
    {
        return $this->runSafely('board_columns', function () use ($request): Response {
            $user = $this->requireUser();
            if ($user instanceof Response) {
                return $user;
            }
            $ownerId = (int) $user['id'];
            $boardId = isset($request->routeParams['boardId']) ? (int) $request->routeParams['boardId'] : null;
            $columnId = isset($request->routeParams['columnId']) ? (int) $request->routeParams['columnId'] : null;

            $payload = [];
            if (in_array($request->method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                $payload = $this->payload($request);
                if (($csrfError = $this->csrfFailure($request, $payload)) !== null) {
                    return $csrfError;
                }
            }

            if ($boardId !== null) {
                if ($this->boards->findForUser($boardId, $ownerId) === null) {
                    return $this->notFound('Доска');
                }
                if ($request->method === 'GET') {
                    return $this->data([
                        'columns' => array_map(static fn ($column): array => $column->toArray(), $this->columns->allForBoard($boardId, $ownerId)),
                    ]);
                }
                if ($request->method === 'POST') {
                    return $this->create($boardId, $ownerId, $payload);
                }
                return $this->error('METHOD_NOT_ALLOWED', 'Этот метод не поддерживается.', 405);
            }

            if ($columnId === null) {
                return $this->error('NOT_FOUND', 'Колонка не найдена.', 404);
            }
            return match ($request->method) {
                'GET' => $this->show($columnId, $ownerId),
                'PATCH', 'PUT' => $this->update($columnId, $ownerId, $payload),
                'DELETE' => $this->delete($columnId, $ownerId),
                default => $this->error('METHOD_NOT_ALLOWED', 'Этот метод не поддерживается.', 405),
            };
        });
    }

    /** @param array<string, mixed> $payload */
    private function create(int $boardId, int $ownerId, array $payload): Response
    {
        $errors = $this->unknownFields($payload, ['name', 'position', '_csrf_token']);
        $name = $this->requiredString($payload, 'name', 1, 120, $errors);
        $position = $this->optionalInteger($payload, 'position', 0, 1000000, $errors);
        if ($errors !== []) {
            return $this->validationError($errors);
        }

        $column = $this->columns->createForBoard($boardId, $ownerId, (string) $name, $position);
        if ($column === null) {
            return $this->notFound('Доска');
        }
        $this->webhooks->emit('column.created', $column->toArray());
        return $this->data(['column' => $column->toArray()], 201, ['Location' => '/api/columns/' . $column->id]);
    }

    private function show(int $columnId, int $ownerId): Response
    {
        $column = $this->columns->findForUser($columnId, $ownerId);
        return $column === null ? $this->notFound('Колонка') : $this->data(['column' => $column->toArray()]);
    }

    /** @param array<string, mixed> $payload */
    private function update(int $columnId, int $ownerId, array $payload): Response
    {
        $errors = $this->unknownFields($payload, ['name', 'position', '_csrf_token']);
        if (!array_key_exists('name', $payload) && !array_key_exists('position', $payload)) {
            $errors['request'] = 'Укажите хотя бы одно поле для изменения.';
        }

        $changes = [];
        if (array_key_exists('name', $payload)) {
            $name = $this->requiredString($payload, 'name', 1, 120, $errors);
            if ($name !== null) {
                $changes['name'] = $name;
            }
        }
        if (array_key_exists('position', $payload)) {
            $position = $this->optionalInteger($payload, 'position', 0, 1000000, $errors);
            if ($position !== null) {
                $changes['position'] = $position;
            }
        }
        if ($errors !== []) {
            return $this->validationError($errors);
        }

        $column = $this->columns->updateForUser($columnId, $ownerId, $changes);
        if ($column === null) {
            return $this->notFound('Колонка');
        }

        $this->webhooks->emit('column.updated', $column->toArray());
        return $this->data(['column' => $column->toArray()]);
    }

    private function delete(int $columnId, int $ownerId): Response
    {
        if (!$this->columns->deleteForUser($columnId, $ownerId)) {
            return $this->notFound('Колонка');
        }

        $this->webhooks->emit('column.deleted', ['id' => $columnId]);
        return $this->noContent();
    }
}
