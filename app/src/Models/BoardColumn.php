<?php

declare(strict_types=1);

namespace App\Models;

use JsonSerializable;

/** Read model for a column belonging to a board. */
final class BoardColumn implements JsonSerializable
{
    private function __construct(
        public readonly int $id,
        public readonly int $boardId,
        public readonly string $name,
        public readonly int $position,
        public readonly string $createdAt,
        public readonly string $updatedAt,
    ) {}

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (int) $row['board_id'],
            (string) $row['name'],
            (int) $row['position'],
            (string) $row['created_at'],
            (string) $row['updated_at'],
        );
    }

    /** @return array<string, int|string> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'board_id' => $this->boardId,
            'name' => $this->name,
            'position' => $this->position,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }

    /** @return array<string, int|string> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
