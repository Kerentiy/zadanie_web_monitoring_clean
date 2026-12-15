<?php

declare(strict_types=1);

use App\BoardColumnRepository;
use App\BoardRepository;
use App\CardRepository;
use App\Database;
use App\Models\User;
use App\Orm;
use App\UserRepository;

describe('Idiorm-backed repositories', function (): void {
    beforeEach(function (): void {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec(<<<'SQL'
            CREATE TABLE boards (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                owner_id INTEGER NOT NULL,
                name TEXT NOT NULL,
                description TEXT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
            SQL);
        $pdo->exec(<<<'SQL'
            CREATE TABLE board_columns (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                board_id INTEGER NOT NULL REFERENCES boards(id) ON DELETE CASCADE,
                name TEXT NOT NULL,
                position INTEGER NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
            SQL);
        $pdo->exec(<<<'SQL'
            CREATE TABLE cards (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                column_id INTEGER NOT NULL REFERENCES board_columns(id) ON DELETE CASCADE,
                title TEXT NOT NULL,
                description TEXT NULL,
                position INTEGER NOT NULL,
                due_at TEXT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
            SQL);
        $pdo->exec(<<<'SQL'
            CREATE TABLE app_users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                email TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
            SQL);

        Database::setConnectionForTests($pdo);
    });

    afterEach(function (): void {
        Database::resetConnectionForTests();
    });

    it('persists boards and scopes every operation to the owner', function (): void {
        $boards = new BoardRepository();
        $created = $boards->create(7, 'Planning', 'Sprint board');

        expect($created->id)->toBe(1);
        expect($created->ownerId)->toBe(7);
        expect($created->name)->toBe('Planning');
        expect($boards->findForUser($created->id, 7)?->name)->toBe('Planning');
        expect($boards->findForUser($created->id, 8))->toBe(null);
        expect(count($boards->allForUser(7)))->toBe(1);
        expect(count($boards->allForUser(8)))->toBe(0);

        $updated = $boards->updateForUser($created->id, 7, ['name' => 'Release plan']);
        expect($updated?->name)->toBe('Release plan');
        expect($boards->updateForUser($created->id, 8, ['name' => 'Not yours']))->toBe(null);
        expect($boards->deleteForUser($created->id, 8))->toBe(false);
        expect($boards->deleteForUser($created->id, 7))->toBe(true);
        expect($boards->findForUser($created->id, 7))->toBe(null);
    });

    it('creates, orders, moves, and cascades columns and cards', function (): void {
        $boards = new BoardRepository();
        $columns = new BoardColumnRepository();
        $cards = new CardRepository();

        $board = $boards->create(7, 'Kanban', null);
        $todo = $columns->createForBoard($board->id, 7, 'To do', null);
        $done = $columns->createForBoard($board->id, 7, 'Done', null);
        expect($todo?->position)->toBe(0);
        expect($done?->position)->toBe(1);
        expect($columns->createForBoard($board->id, 8, 'Not yours', null))->toBe(null);

        $first = $cards->createForColumn($todo->id, 7, 'First', null, null, null);
        $moving = $cards->createForColumn($todo->id, 7, 'Second', null, null, null);
        expect($first?->position)->toBe(0);
        expect($moving?->position)->toBe(1);
        expect(count($cards->allForColumn($todo->id, 7)))->toBe(2);
        expect($cards->findForUser($first->id, 8))->toBe(null);

        $moved = $cards->updateForUser($moving->id, 7, ['column_id' => $done->id]);
        expect($moved?->columnId)->toBe($done->id);
        expect($moved?->position)->toBe(0);
        expect(count($cards->allForColumn($done->id, 7)))->toBe(1);

        expect($boards->deleteForUser($board->id, 7))->toBe(true);
        expect($columns->findForUser($todo->id, 7))->toBe(null);
        expect($cards->findForUser($first->id, 7))->toBe(null);
    });

    it('keeps password hashes out of the serialized user model', function (): void {
        $users = new UserRepository();
        $created = $users->create('person@example.test', 'test-password-hash');

        expect($created)->toBeAnInstanceOf(User::class);
        expect($created?->email)->toBe('person@example.test');
        expect($created?->passwordHash())->toBe(null);

        $found = $users->findByEmail('person@example.test');
        expect($found?->passwordHash())->toBe('test-password-hash');
        expect($found?->jsonSerialize())->toBe([
            'id' => $created?->id,
            'email' => 'person@example.test',
        ]);
        expect($users->findById($created?->id ?? 0)?->passwordHash())->toBe(null);
    });

    it('rejects unsafe table identifiers before building a query', function (): void {
        $thrown = false;
        try {
            Orm::table('boards; DROP TABLE app_users');
        } catch (RuntimeException) {
            $thrown = true;
        }

        expect($thrown)->toBe(true);
    });
});
