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
            // SQLite-backed unit specs have no row-level locks; production PostgreSQL does.
            $rowLock = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'pgsql' ? ' FOR UPDATE' : '';
            $board = $pdo->prepare('SELECT id FROM boards WHERE id = :id AND owner_id = :owner_id' . $rowLock);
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

            $record = Orm::table('board_columns')->create([
                'board_id' => $boardId,
                'name' => $name,
                'position' => $position,
            ]);
            if (!$record->save()) {
                throw new \RuntimeException('Unable to create board column.');
            }

            $stmt = $pdo->prepare(<<<'SQL'
                SELECT id, board_id, name, position, created_at, updated_at
                FROM board_columns WHERE id = :id
                SQL);
            $stmt->execute(['id' => (int) $record->id()]);
            $row = $stmt->fetch();
            if ($row === false) {
                throw new \RuntimeException('The inserted board column could not be reloaded.');
            }
            $column = BoardColumn::fromRow($row);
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
        $allowedChanges = array_intersect_key($changes, array_flip(['name', 'position']));
        $existing = $this->findForUser($id, $ownerId);
        if ($existing === null || $allowedChanges === []) {
            return $existing;
        }

        $record = Orm::table('board_columns')->where('id', $id)->find_one();
        if ($record === false) {
            return null;
        }
        foreach ($allowedChanges as $field => $value) {
            $record->set($field, $value);
        }
        $record->set_expr('updated_at', 'CURRENT_TIMESTAMP')->save();

        return $this->findForUser($id, $ownerId);
    }

    public function deleteForUser(int $id, int $ownerId): bool
    {
        if ($this->findForUser($id, $ownerId) === null) {
            return false;
        }

        Orm::table('board_columns')->where('id', $id)->delete_many();
        return \ORM::get_last_statement()->rowCount() > 0;
    }
}
