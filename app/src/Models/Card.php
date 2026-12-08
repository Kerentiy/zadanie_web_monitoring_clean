<?php

declare(strict_types=1);

namespace App\Models;

use JsonSerializable;

/** Read model for a card within a board column. */
final class Card implements JsonSerializable
{
    private function __construct(
        public readonly int $id,
        public readonly int $columnId,
        public readonly string $title,
        public readonly ?string $description,
        public readonly int $position,
        public readonly ?string $dueAt,
        public readonly string $createdAt,
        public readonly string $updatedAt,
    ) {}

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (int) $row['column_id'],
            (string) $row['title'],
            isset($row['description']) ? (string) $row['description'] : null,
            (int) $row['position'],
            isset($row['due_at']) ? (string) $row['due_at'] : null,
            (string) $row['created_at'],
            (string) $row['updated_at'],
        );
    }

    /** @return array<string, int|string|null> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'column_id' => $this->columnId,
            'title' => $this->title,
            'description' => $this->description,
            'position' => $this->position,
            'due_at' => $this->dueAt,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }

    /** @return array<string, int|string|null> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
