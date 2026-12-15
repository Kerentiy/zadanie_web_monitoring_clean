<?php

declare(strict_types=1);

namespace App;

use App\Models\Board;
use RuntimeException;

final class BoardRepository
{
    /** @return list<Board> */
    public function allForUser(int $ownerId): array
    {
        $rows = Orm::table('boards')
            ->where('owner_id', $ownerId)
            ->order_by_desc('updated_at')
            ->order_by_desc('id')
            ->find_array();

        return array_map(Board::fromRow(...), $rows);
    }

    public function findForUser(int $id, int $ownerId): ?Board
    {
        $row = Orm::table('boards')
            ->where('id', $id)
            ->where('owner_id', $ownerId)
            ->find_one();

        return $row === false ? null : Board::fromRow($row->as_array());
    }

    public function create(int $ownerId, string $name, ?string $description): Board
    {
        $record = Orm::table('boards')->create([
            'owner_id' => $ownerId,
            'name' => $name,
            'description' => $description,
        ]);
        $record->save();

        return $this->findForUser((int) $record->id(), $ownerId)
            ?? throw new RuntimeException('The inserted board could not be reloaded.');
    }

    /** @param array{name?: string, description?: string|null} $changes */
    public function updateForUser(int $id, int $ownerId, array $changes): ?Board
    {
        $allowedChanges = array_intersect_key($changes, array_flip(['name', 'description']));
        $existing = $this->findForUser($id, $ownerId);
        if ($existing === null || $allowedChanges === []) {
            return $existing;
        }

        $record = Orm::table('boards')->where('id', $id)->find_one();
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

        Orm::table('boards')->where('id', $id)->where('owner_id', $ownerId)->delete_many();
        return \ORM::get_last_statement()->rowCount() > 0;
    }
}
