<?php

declare(strict_types=1);

namespace App;

use App\Models\Card;
use Throwable;

final class CardRepository
{
    /** @return list<Card> */
    public function allForColumn(int $columnId, int $ownerId): array
    {
        $stmt = Database::connect()->prepare(<<<'SQL'
            SELECT c.id, c.column_id, c.title, c.description, c.position, c.due_at, c.created_at, c.updated_at
            FROM cards c
            INNER JOIN board_columns bc ON bc.id = c.column_id
            INNER JOIN boards b ON b.id = bc.board_id
            WHERE c.column_id = :column_id AND b.owner_id = :owner_id
            ORDER BY c.position, c.id
            SQL);
        $stmt->execute(['column_id' => $columnId, 'owner_id' => $ownerId]);
        return array_map(Card::fromRow(...), $stmt->fetchAll());
    }

    public function findForUser(int $id, int $ownerId): ?Card
    {
        $stmt = Database::connect()->prepare(<<<'SQL'
            SELECT c.id, c.column_id, c.title, c.description, c.position, c.due_at, c.created_at, c.updated_at
            FROM cards c
            INNER JOIN board_columns bc ON bc.id = c.column_id
            INNER JOIN boards b ON b.id = bc.board_id
            WHERE c.id = :id AND b.owner_id = :owner_id
            SQL);
        $stmt->execute(['id' => $id, 'owner_id' => $ownerId]);
        $row = $stmt->fetch();
        return $row === false ? null : Card::fromRow($row);
    }

    public function createForColumn(
        int $columnId,
        int $ownerId,
        string $title,
        ?string $description,
        ?int $position,
        ?string $dueAt,
    ): ?Card {
        $pdo = Database::connect();
        $pdo->beginTransaction();
        try {
            // Lock the parent column while calculating a position to avoid duplicate defaults.
            $rowLock = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'pgsql' ? ' FOR UPDATE OF bc' : '';
            $columnSql = <<<'SQL'
                SELECT bc.id
                FROM board_columns bc
                INNER JOIN boards b ON b.id = bc.board_id
                WHERE bc.id = :column_id AND b.owner_id = :owner_id
                SQL;
            $column = $pdo->prepare($columnSql . $rowLock);
            $column->execute(['column_id' => $columnId, 'owner_id' => $ownerId]);
            if ($column->fetchColumn() === false) {
                $pdo->rollBack();
                return null;
            }

            if ($position === null) {
                $next = $pdo->prepare('SELECT COALESCE(MAX(position), -1) + 1 FROM cards WHERE column_id = :column_id');
                $next->execute(['column_id' => $columnId]);
                $position = (int) $next->fetchColumn();
            }

            $record = Orm::table('cards')->create([
                'column_id' => $columnId,
                'title' => $title,
                'description' => $description,
                'position' => $position,
                'due_at' => $dueAt,
            ]);
            if (!$record->save()) {
                throw new \RuntimeException('Unable to create card.');
            }

            $row = $this->findRowInTransaction($pdo, (int) $record->id(), $ownerId);
            if ($row === false) {
                throw new \RuntimeException('The inserted card could not be reloaded.');
            }
            $card = Card::fromRow($row);
            $pdo->commit();
            return $card;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @param array{title?: string, description?: string|null, position?: int, due_at?: string|null, column_id?: int} $changes
     */
    public function updateForUser(int $id, int $ownerId, array $changes): ?Card
    {
        $pdo = Database::connect();
        $pdo->beginTransaction();
        try {
            $rowLock = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'pgsql' ? ' FOR UPDATE OF c' : '';
            $currentSql = <<<'SQL'
                SELECT c.id, c.column_id
                FROM cards c
                INNER JOIN board_columns bc ON bc.id = c.column_id
                INNER JOIN boards b ON b.id = bc.board_id
                WHERE c.id = :id AND b.owner_id = :owner_id
                SQL;
            $current = $pdo->prepare($currentSql . $rowLock);
            $current->execute(['id' => $id, 'owner_id' => $ownerId]);
            $existing = $current->fetch();
            if ($existing === false) {
                $pdo->rollBack();
                return null;
            }

            if (isset($changes['column_id'])) {
                $targetLock = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'pgsql' ? ' FOR UPDATE OF bc' : '';
                $targetSql = <<<'SQL'
                    SELECT bc.id
                    FROM board_columns bc
                    INNER JOIN boards b ON b.id = bc.board_id
                    WHERE bc.id = :column_id AND b.owner_id = :owner_id
                    SQL;
                $target = $pdo->prepare($targetSql . $targetLock);
                $target->execute(['column_id' => $changes['column_id'], 'owner_id' => $ownerId]);
                if ($target->fetchColumn() === false) {
                    $pdo->rollBack();
                    return null;
                }

                if ($changes['column_id'] !== (int) $existing['column_id'] && !array_key_exists('position', $changes)) {
                    $next = $pdo->prepare('SELECT COALESCE(MAX(position), -1) + 1 FROM cards WHERE column_id = :column_id');
                    $next->execute(['column_id' => $changes['column_id']]);
                    $changes['position'] = (int) $next->fetchColumn();
                }
            }

            $allowedChanges = array_intersect_key($changes, array_flip(['column_id', 'title', 'description', 'position', 'due_at']));
            if ($allowedChanges === []) {
                $row = $this->findRowInTransaction($pdo, $id, $ownerId);
                $pdo->commit();
                return $row === false ? null : Card::fromRow($row);
            }

            $record = Orm::table('cards')->where('id', $id)->find_one();
            if ($record === false) {
                $pdo->rollBack();
                return null;
            }

            foreach ($allowedChanges as $field => $value) {
                $record->set($field, $value);
            }
            $record->set_expr('updated_at', 'CURRENT_TIMESTAMP')->save();

            $row = $this->findRowInTransaction($pdo, $id, $ownerId);
            $pdo->commit();
            return $row === false ? null : Card::fromRow($row);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function deleteForUser(int $id, int $ownerId): bool
    {
        if ($this->findForUser($id, $ownerId) === null) {
            return false;
        }

        Orm::table('cards')->where('id', $id)->delete_many();
        return \ORM::get_last_statement()->rowCount() > 0;
    }

    /** @return array<string, mixed>|false */
    private function findRowInTransaction(\PDO $pdo, int $id, int $ownerId): array|false
    {
        $stmt = $pdo->prepare(<<<'SQL'
            SELECT c.id, c.column_id, c.title, c.description, c.position, c.due_at, c.created_at, c.updated_at
            FROM cards c
            INNER JOIN board_columns bc ON bc.id = c.column_id
            INNER JOIN boards b ON b.id = bc.board_id
            WHERE c.id = :id AND b.owner_id = :owner_id
            SQL);
        $stmt->execute(['id' => $id, 'owner_id' => $ownerId]);
        return $stmt->fetch();
    }
}
