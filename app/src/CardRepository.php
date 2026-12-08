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
            $column = $pdo->prepare(<<<'SQL'
                SELECT bc.id
                FROM board_columns bc
                INNER JOIN boards b ON b.id = bc.board_id
                WHERE bc.id = :column_id AND b.owner_id = :owner_id
                FOR UPDATE OF bc
                SQL);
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

            $stmt = $pdo->prepare(<<<'SQL'
                INSERT INTO cards (column_id, title, description, position, due_at)
                VALUES (:column_id, :title, :description, :position, :due_at)
                RETURNING id, column_id, title, description, position, due_at, created_at, updated_at
                SQL);
            $stmt->execute([
                'column_id' => $columnId,
                'title' => $title,
                'description' => $description,
                'position' => $position,
                'due_at' => $dueAt,
            ]);
            $card = Card::fromRow($stmt->fetch());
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
            $current = $pdo->prepare(<<<'SQL'
                SELECT c.id, c.column_id
                FROM cards c
                INNER JOIN board_columns bc ON bc.id = c.column_id
                INNER JOIN boards b ON b.id = bc.board_id
                WHERE c.id = :id AND b.owner_id = :owner_id
                FOR UPDATE OF c
                SQL);
            $current->execute(['id' => $id, 'owner_id' => $ownerId]);
            $existing = $current->fetch();
            if ($existing === false) {
                $pdo->rollBack();
                return null;
            }

            if (isset($changes['column_id'])) {
                $target = $pdo->prepare(<<<'SQL'
                    SELECT bc.id
                    FROM board_columns bc
                    INNER JOIN boards b ON b.id = bc.board_id
                    WHERE bc.id = :column_id AND b.owner_id = :owner_id
                    FOR UPDATE OF bc
                    SQL);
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

            $assignments = [];
            $params = ['id' => $id, 'owner_id' => $ownerId];
            foreach (['column_id', 'title', 'description', 'position', 'due_at'] as $field) {
                if (!array_key_exists($field, $changes)) {
                    continue;
                }
                $assignments[] = $field . ' = :' . $field;
                $params[$field] = $changes[$field];
            }

            if ($assignments !== []) {
                $assignments[] = 'updated_at = now()';
                $stmt = $pdo->prepare(
                    'UPDATE cards c SET ' . implode(', ', $assignments)
                    . ' FROM board_columns bc, boards b '
                    . 'WHERE c.id = :id AND c.column_id = bc.id AND bc.board_id = b.id AND b.owner_id = :owner_id '
                    . 'RETURNING c.id, c.column_id, c.title, c.description, c.position, c.due_at, c.created_at, c.updated_at'
                );
                $stmt->execute($params);
                $row = $stmt->fetch();
            } else {
                $row = $this->findRowInTransaction($pdo, $id, $ownerId);
            }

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
        $stmt = Database::connect()->prepare(<<<'SQL'
            DELETE FROM cards c
            USING board_columns bc, boards b
            WHERE c.id = :id AND c.column_id = bc.id AND bc.board_id = b.id AND b.owner_id = :owner_id
            SQL);
        $stmt->execute(['id' => $id, 'owner_id' => $ownerId]);
        return $stmt->rowCount() > 0;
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
