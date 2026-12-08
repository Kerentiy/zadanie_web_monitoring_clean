<?php

declare(strict_types=1);

namespace App;

use App\Models\Board;
use PDO;

final class BoardRepository
{
    /** @return list<Board> */
    public function allForUser(int $ownerId): array
    {
        $stmt = Database::connect()->prepare(
            'SELECT id, owner_id, name, description, created_at, updated_at '
            . 'FROM boards WHERE owner_id = :owner_id ORDER BY updated_at DESC, id DESC'
        );
        $stmt->execute(['owner_id' => $ownerId]);
        return array_map(Board::fromRow(...), $stmt->fetchAll());
    }

    public function findForUser(int $id, int $ownerId): ?Board
    {
        $stmt = Database::connect()->prepare(
            'SELECT id, owner_id, name, description, created_at, updated_at '
            . 'FROM boards WHERE id = :id AND owner_id = :owner_id'
        );
        $stmt->execute(['id' => $id, 'owner_id' => $ownerId]);
        $row = $stmt->fetch();
        return $row === false ? null : Board::fromRow($row);
    }

    public function create(int $ownerId, string $name, ?string $description): Board
    {
        $stmt = Database::connect()->prepare(<<<'SQL'
            INSERT INTO boards (owner_id, name, description)
            VALUES (:owner_id, :name, :description)
            RETURNING id, owner_id, name, description, created_at, updated_at
            SQL);
        $stmt->execute(['owner_id' => $ownerId, 'name' => $name, 'description' => $description]);
        return Board::fromRow($stmt->fetch());
    }

    /** @param array{name?: string, description?: string|null} $changes */
    public function updateForUser(int $id, int $ownerId, array $changes): ?Board
    {
        $assignments = [];
        $params = ['id' => $id, 'owner_id' => $ownerId];
        foreach (['name', 'description'] as $field) {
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
            'UPDATE boards SET ' . implode(', ', $assignments)
            . ' WHERE id = :id AND owner_id = :owner_id '
            . 'RETURNING id, owner_id, name, description, created_at, updated_at'
        );
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : Board::fromRow($row);
    }

    public function deleteForUser(int $id, int $ownerId): bool
    {
        $stmt = Database::connect()->prepare('DELETE FROM boards WHERE id = :id AND owner_id = :owner_id');
        $stmt->execute(['id' => $id, 'owner_id' => $ownerId]);
        return $stmt->rowCount() > 0;
    }
}
