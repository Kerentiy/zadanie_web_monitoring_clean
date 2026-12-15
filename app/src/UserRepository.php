<?php

declare(strict_types=1);

namespace App;

use App\Models\User;
use PDOException;

final class UserRepository
{
    public function create(string $email, string $passwordHash): ?User
    {
        try {
            $record = Orm::table('app_users')->create([
                'email' => $email,
                'password_hash' => $passwordHash,
            ]);
            if (!$record->save()) {
                return null;
            }

            return User::fromRow([
                'id' => $record->id(),
                'email' => $email,
            ]);
        } catch (PDOException $e) {
            $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
            if ($sqlState === '23505') {
                return null;
            }
            throw $e;
        }
    }

    public function findByEmail(string $email): ?User
    {
        $record = Orm::table('app_users')
            ->select_many('id', 'email', 'password_hash')
            ->where('email', $email)
            ->find_one();

        return $record === false ? null : User::fromRow($record->as_array());
    }

    public function findById(int $id): ?User
    {
        $record = Orm::table('app_users')
            ->select_many('id', 'email')
            ->where('id', $id)
            ->find_one();

        return $record === false ? null : User::fromRow($record->as_array());
    }
}
