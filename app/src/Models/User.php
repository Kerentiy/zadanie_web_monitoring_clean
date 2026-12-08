<?php

declare(strict_types=1);

namespace App\Models;

use JsonSerializable;

/** User model; the password hash is deliberately omitted from serialized data. */
final class User implements JsonSerializable
{
    private function __construct(
        public readonly int $id,
        public readonly string $email,
        private readonly ?string $storedPasswordHash,
    ) {}

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (string) $row['email'],
            isset($row['password_hash']) ? (string) $row['password_hash'] : null,
        );
    }

    public function passwordHash(): ?string
    {
        return $this->storedPasswordHash;
    }

    /** @return array{id: int, email: string} */
    public function toArray(): array
    {
        return ['id' => $this->id, 'email' => $this->email];
    }

    /** @return array{id: int, email: string} */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
