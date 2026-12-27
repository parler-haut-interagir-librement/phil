<?php

declare(strict_types=1);

/*
 * One racer of ServerTestCase: connects to the server, waits until the starting file exists, does its action, and
 * prints what came of it: "done", what it counted, the refusal, or the class of the exception.
 */

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Phil\EditorialCalendar\ItemState;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendarBundle\Domain\Exception\InputRefused;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\World;

// The monorepo's, or that of the package installed alone.
foreach ([dirname(__DIR__, 4).'/vendor/autoload.php', dirname(__DIR__, 2).'/vendor/autoload.php'] as $autoload) {
    if (is_file($autoload)) {
        require $autoload;

        break;
    }
}

$arguments = is_array($_SERVER['argv'] ?? null) ? array_map(static fn (mixed $argument): string => is_string($argument) ? $argument : '', array_values($_SERVER['argv'])) : [];
[, $url, $action, $target, $other, $barrier] = [...$arguments, '', '', '', '', '', ''];
$connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
$connection->getServerVersion();
$world = new World($connection, create: false);
$world->publisher->before = static function (PlannedItem $item) use ($connection): void {
    $connection->insert('phil_editorial_test_article', ['item' => $item->id]);
};
// A form reads the revision before the race.
$revision = 'due' === $action || 'publish-batch' === $action ? 0 : $world->read($target)->revision();
$batchRevision = 'publish-batch' === $action ? $world->readBatch($target)->revision() : 0;
$deadline = microtime(true) + 10.0;

while (!file_exists($barrier) && microtime(true) < $deadline) {
    usleep(500);
}

try {
    $done = match ($action) {
        'due' => $world->publications->publishDue()->published,
        'publish-batch' => $world->publications->publishBatch($target, $batchRevision),
        'publish' => $world->publications->publishItem($target, $revision),
        'join' => $world->planner->joinBatch($target, $revision, $other),
        'leave' => $world->planner->leaveBatch($target, $revision),
        'withdraw' => $world->planner->moveTo($target, $revision, ItemState::Withdrawn),
        'remove' => $world->planner->remove($target, $revision),
        'edit' => $world->planner->edit($target, $revision, World::input($other, 'article:one', '2026-05-07 12:00')),
        default => throw new LogicException('No such action.'),
    };
    echo is_int($done) ? $done : 'done', "\n";
} catch (InputRefused $refused) {
    echo $refused->refusal->value, "\n";
} catch (Exception $exception) {
    echo new ReflectionClass($exception)->getShortName(), "\n";
}
