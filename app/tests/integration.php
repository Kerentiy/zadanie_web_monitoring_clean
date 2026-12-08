<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\BoardColumnRepository;
use App\BoardRepository;
use App\CardRepository;
use App\Database;
use App\MigrationRunner;
use App\UserRepository;

$ids = [];
$exitCode = 0;
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new \RuntimeException($message);
    }
};

try {
    (new MigrationRunner())->migrate();
    $users = new UserRepository();
    $boards = new BoardRepository();
    $columns = new BoardColumnRepository();
    $cards = new CardRepository();

    $owner = $users->create('owner-' . bin2hex(random_bytes(8)) . '@example.test', password_hash('integration-password', PASSWORD_DEFAULT));
    if ($owner === null) {
        throw new \RuntimeException('Unable to create integration owner.');
    }
    $ids[] = $owner->id;

    $other = $users->create('other-' . bin2hex(random_bytes(8)) . '@example.test', password_hash('integration-password', PASSWORD_DEFAULT));
    if ($other === null) {
        throw new \RuntimeException('Unable to create second integration user.');
    }
    $ids[] = $other->id;

    $board = $boards->create($owner->id, 'Integration board', null);
    $firstColumn = $columns->createForBoard($board->id, $owner->id, 'To do', null);
    $secondColumn = $columns->createForBoard($board->id, $owner->id, 'Done', null);
    if ($firstColumn === null || $secondColumn === null) {
        throw new \RuntimeException('Unable to create integration columns.');
    }
    $firstCard = $cards->createForColumn($firstColumn->id, $owner->id, 'First card', null, null, null);
    $movingCard = $cards->createForColumn($firstColumn->id, $owner->id, 'Second card', null, null, null);
    if ($firstCard === null || $movingCard === null) {
        throw new \RuntimeException('Unable to create integration cards.');
    }

    $assert($firstColumn->position === 0 && $secondColumn->position === 1, 'Default column positions are not assigned in order.');
    $assert($firstCard->position === 0 && $movingCard->position === 1, 'Default card positions are not assigned in order.');
    $moved = $cards->updateForUser($movingCard->id, $owner->id, ['column_id' => $secondColumn->id]);
    $assert($moved !== null && $moved->columnId === $secondColumn->id && $moved->position === 0, 'Moving a card did not append it to the target column.');

    $assert($boards->findForUser($board->id, $other->id) === null, 'Another user can read a board.');
    $assert($columns->findForUser($firstColumn->id, $other->id) === null, 'Another user can read a board column.');
    $assert($cards->findForUser($firstCard->id, $other->id) === null, 'Another user can read a card.');

    $assert($boards->deleteForUser($board->id, $owner->id), 'The owner could not delete the board.');
    $assert($columns->findForUser($firstColumn->id, $owner->id) === null, 'Deleting a board did not cascade to its columns.');
    $assert($cards->findForUser($firstCard->id, $owner->id) === null, 'Deleting a board did not cascade to its cards.');

    fwrite(STDOUT, "PASS PostgreSQL CRUD, ownership, ordering and cascade integration\n");
} catch (\Throwable $e) {
    fwrite(STDERR, 'FAIL PostgreSQL integration: ' . $e->getMessage() . "\n");
    $exitCode = 1;
} finally {
    if ($ids !== []) {
        $pdo = Database::connect();
        $delete = $pdo->prepare('DELETE FROM app_users WHERE id = :id');
        foreach ($ids as $id) {
            $delete->execute(['id' => $id]);
        }
    }
}

exit($exitCode);
