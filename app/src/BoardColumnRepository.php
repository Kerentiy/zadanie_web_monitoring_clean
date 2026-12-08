<?php

declare(strict_types=1);

namespace App;

use App\Models\BoardColumn;
use Throwable;

final class BoardColumnRepository
{
    /** @return list<BoardColumn> */
    public function allForBoard(int $boardId, int $ownerId): array
    {
        $stmt = Database::connect()->prepare(<<<'SQL'
            SELECT c.id, c.board_id, c.name, c.position, c.created_at, c.updated_at
            FROM board_columns c
            INNER JOIN boards b ON b.id = c.board_id
            WHERE c.board_id = :board_id AND b.owner_id = :owner_id
            ORDER BY c.position, c.id
            SQL);
        $stmt->execute(['board_id' => $boardId, 'owner_id' => $ownerId]);
        return array_map(BoardColumn::fromRow(...), $stmt->fetchAll());
    }

    public function findForUser(int $id, int $ownerId): ?BoardColumn
    {
        $stmt = Database::connect()->prepare(<<<'SQL'
            SELECT c.id, c.board_id, c.name, c.position, c.created_at, c.updated_at
            FROM board_columns c
            INNER JOIN boards b ON b.id = c.board_id
            WHERE c.id = :id AND b.owner_id = :owner_id
            SQL);
        $stmt->execute(['id' => $id, 'owner_id' => $ownerId]);
        $row = $stmt->fetch();
        return $row === false ? null : BoardColumn::fromRow($row);
    }

    public function createForBoard(int $boardId, int $ownerId, string $name, ?int $position): ?BoardColumn
    {
        $pdo = Database::connect();
        $pdo->beginTransaction();
        try {
            // Serialize inserts for this board so automatic positions remain predictable.
            $board = $pdo->prepare('SELECT id FROM boards WHERE id = :id AND owner_id = :owner_id FOR UPDATE');
            $board->execute(['id' => $boardId, 'owner_id' => $ownerId]);
            if ($board->fetchColumn() === false) {
                $pdo->rollBack();
                return null;
            }

            if ($position === null) {
                $next = $pdo->prepare('SELECT COALESCE(MAX(position), -1) + 1 FROM board_columns WHERE board_id = :board_id');
                $next->execute(['board_id' => $boardId]);
                $position = (int) $next->fetchColumn();
            }

            $stmt = $pdo->prepare(<<<'SQL'
                INSERT INTO board_columns (board_id, name, position)
                VALUES (:board_id, :name, :position)
                RETURNING id, board_id, name, position, created_at, updated_at
                SQL);
            $stmt->execute(['board_id' => $boardId, 'name' => $name, 'position' => $position]);
            $column = BoardColumn::fromRow($stmt->fetch());
            $pdo->commit();
            return $column;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** @param array{name?: string, position?: int} $changes */
    public function updateForUser(int $id, int $ownerId, array $changes): ?BoardColumn
    {
        $assignments = [];
        $params = ['id' => $id, 'owner_id' => $ownerId];
        foreach (['name', 'position'] as $field) {
            if (!array_key_exists($field, $changes)) {
                continue;
            }
            $assignments[] = $field . ' = :' . $field;
            $params[$field] = $changes[$field];
        }
        if ($assignments === []) {
            return $this->findForUser($id, $ownerId);
        }

        $assignments[] = 'updated_at = now()';
        $stmt = Database::connect()->prepare(
            'UPDATE board_columns c SET ' . implode(', ', $assignments)
            . ' FROM boards b WHERE c.id = :id AND c.board_id = b.id AND b.owner_id = :owner_id '
            . 'RETURNING c.id, c.board_id, c.name, c.position, c.created_at, c.updated_at'
        );
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : BoardColumn::fromRow($row);
    }

    public function deleteForUser(int $id, int $ownerId): bool
    {
        $stmt = Database::connect()->prepare(<<<'SQL'
            DELETE FROM board_columns c
            USING boards b
            WHERE c.id = :id AND c.board_id = b.id AND b.owner_id = :owner_id
            SQL);
        $stmt->execute(['id' => $id, 'owner_id' => $ownerId]);
        return $stmt->rowCount() > 0;
    }
}
