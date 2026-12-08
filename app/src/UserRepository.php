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
            $stmt = Database::connect()->prepare(
                'INSERT INTO app_users (email, password_hash) VALUES (:email, :password_hash) RETURNING id, email'
            );
            $stmt->execute(['email' => $email, 'password_hash' => $passwordHash]);
            $user = $stmt->fetch();
            return $user === false ? null : User::fromRow($user);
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
        $stmt = Database::connect()->prepare(
            'SELECT id, email, password_hash FROM app_users WHERE email = :email'
        );
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();
        return $user === false ? null : User::fromRow($user);
    }

    public function findById(int $id): ?User
    {
        $stmt = Database::connect()->prepare('SELECT id, email FROM app_users WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $user = $stmt->fetch();
        return $user === false ? null : User::fromRow($user);
    }
}
