<?php

declare(strict_types=1);

namespace App;

final class CardController extends ApiController
{
    private readonly WebhookNotifier $webhooks;

    public function __construct(
        AuthService $auth,
        private readonly BoardColumnRepository $columns,
        private readonly CardRepository $cards,
        ?WebhookNotifier $webhooks = null,
    ) {
        parent::__construct($auth);
        $this->webhooks = $webhooks ?? new WebhookNotifier();
    }

    public function __invoke(Request $request): Response
    {
        return $this->runSafely('cards', function () use ($request): Response {
            $user = $this->requireUser();
            if ($user instanceof Response) {
                return $user;
            }
            $ownerId = (int) $user['id'];
            $columnId = isset($request->routeParams['columnId']) ? (int) $request->routeParams['columnId'] : null;
            $cardId = isset($request->routeParams['cardId']) ? (int) $request->routeParams['cardId'] : null;

            $payload = [];
            if (in_array($request->method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                $payload = $this->payload($request);
                if (($csrfError = $this->csrfFailure($request, $payload)) !== null) {
                    return $csrfError;
                }
            }

            if ($columnId !== null) {
                if ($this->columns->findForUser($columnId, $ownerId) === null) {
                    return $this->notFound('Колонка');
                }
                if ($request->method === 'GET') {
                    return $this->data([
                        'cards' => array_map(static fn ($card): array => $card->toArray(), $this->cards->allForColumn($columnId, $ownerId)),
                    ]);
                }
                if ($request->method === 'POST') {
                    return $this->create($columnId, $ownerId, $payload);
                }
                return $this->error('METHOD_NOT_ALLOWED', 'Этот метод не поддерживается.', 405);
            }

            if ($cardId === null) {
                return $this->error('NOT_FOUND', 'Карточка не найдена.', 404);
            }
            return match ($request->method) {
                'GET' => $this->show($cardId, $ownerId),
                'PATCH', 'PUT' => $this->update($cardId, $ownerId, $payload),
                'DELETE' => $this->delete($cardId, $ownerId),
                default => $this->error('METHOD_NOT_ALLOWED', 'Этот метод не поддерживается.', 405),
            };
        });
    }

    /** @param array<string, mixed> $payload */
    private function create(int $columnId, int $ownerId, array $payload): Response
    {
        $errors = $this->unknownFields($payload, ['title', 'description', 'position', 'due_at', '_csrf_token']);
        $title = $this->requiredString($payload, 'title', 1, 200, $errors);
        $description = $this->optionalString($payload, 'description', 20000, $errors);
        $position = $this->optionalInteger($payload, 'position', 0, 1000000, $errors);
        $dueAt = $this->optionalDateTime($payload, 'due_at', $errors);
        if ($errors !== []) {
            return $this->validationError($errors);
        }

        $card = $this->cards->createForColumn($columnId, $ownerId, (string) $title, $description, $position, $dueAt);
        if ($card === null) {
            return $this->notFound('Колонка');
        }
        $this->webhooks->emit('card.created', $card->toArray());
        return $this->data(['card' => $card->toArray()], 201, ['Location' => '/api/cards/' . $card->id]);
    }

    private function show(int $cardId, int $ownerId): Response
    {
        $card = $this->cards->findForUser($cardId, $ownerId);
        return $card === null ? $this->notFound('Карточка') : $this->data(['card' => $card->toArray()]);
    }

    /** @param array<string, mixed> $payload */
    private function update(int $cardId, int $ownerId, array $payload): Response
    {
        $errors = $this->unknownFields($payload, ['title', 'description', 'position', 'due_at', 'column_id', '_csrf_token']);
        $mutable = ['title', 'description', 'position', 'due_at', 'column_id'];
        if (array_intersect(array_keys($payload), $mutable) === []) {
            $errors['request'] = 'Укажите хотя бы одно поле для изменения.';
        }

        $changes = [];
        if (array_key_exists('title', $payload)) {
            $title = $this->requiredString($payload, 'title', 1, 200, $errors);
            if ($title !== null) {
                $changes['title'] = $title;
            }
        }
        if (array_key_exists('description', $payload)) {
            $changes['description'] = $this->optionalString($payload, 'description', 20000, $errors);
        }
        if (array_key_exists('position', $payload)) {
            $position = $this->optionalInteger($payload, 'position', 0, 1000000, $errors);
            if ($position !== null) {
                $changes['position'] = $position;
            }
        }
        if (array_key_exists('due_at', $payload)) {
            $changes['due_at'] = $this->optionalDateTime($payload, 'due_at', $errors);
        }
        if (array_key_exists('column_id', $payload)) {
            $columnId = $this->optionalInteger($payload, 'column_id', 1, PHP_INT_MAX, $errors);
            if ($columnId !== null) {
                $changes['column_id'] = $columnId;
            }
        }
        if ($errors !== []) {
            return $this->validationError($errors);
        }

        $card = $this->cards->updateForUser($cardId, $ownerId, $changes);
        if ($card === null) {
            return $this->notFound('Карточка');
        }

        $this->webhooks->emit('card.updated', $card->toArray());
        return $this->data(['card' => $card->toArray()]);
    }

    private function delete(int $cardId, int $ownerId): Response
    {
        if (!$this->cards->deleteForUser($cardId, $ownerId)) {
            return $this->notFound('Карточка');
        }

        $this->webhooks->emit('card.deleted', ['id' => $cardId]);
        return $this->noContent();
    }
}
