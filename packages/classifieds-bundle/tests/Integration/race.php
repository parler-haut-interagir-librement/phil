<?php

declare(strict_types=1);

/*
 * One racer of ServerTestCase: connects to the server, waits until the starting file exists, does its action as a
 * member, and prints what came of it: "done", the refusal, or the class of the exception.
 */

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Phil\ClassifiedsBundle\Domain\Outcome;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\World;
use Phil\Listings\Exception\ResponseRefused;
use Phil\Listings\Moderation;
use Phil\Listings\ResponseId;

// The monorepo's, or that of the package installed alone.
foreach ([dirname(__DIR__, 4).'/vendor/autoload.php', dirname(__DIR__, 2).'/vendor/autoload.php'] as $autoload) {
    if (is_file($autoload)) {
        require $autoload;

        break;
    }
}

$arguments = is_array($_SERVER['argv'] ?? null) ? array_map(static fn (mixed $argument): string => is_string($argument) ? $argument : '', array_values($_SERVER['argv'])) : [];
[, $url, $action, $target, $member, $barrier] = [...$arguments, '', '', '', '', '', ''];
$connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
$connection->getServerVersion();
$world = new World($connection, create: false, moderation: in_array($action, ['approve', 'edit'], true) ? Moderation::BeforePublication : Moderation::AfterPublication, maxOpenResponses: 3);
$world->clock->modify('+1 minute');

$deadline = microtime(true) + 10.0;

while (!file_exists($barrier) && microtime(true) < $deadline) {
    usleep(500);
}

try {
    match ($action) {
        'respond' => $world->respond($member, $target),
        'accept' => $world->responses->accept(ResponseId::of($target), World::member($member)),
        'close' => $world->ads->close(World::id($target), World::member($member), Outcome::Sold),
        'approve' => $world->ads->approve(World::id($target), 1),
        'edit' => $world->ads->edit(World::id($target), World::member($member), World::content(title: 'Changed')),
        default => throw new LogicException('No such action.'),
    };
    echo "done\n";
} catch (ResponseRefused $refused) {
    echo $refused->refusal->value, "\n";
} catch (Exception $exception) {
    echo new ReflectionClass($exception)->getShortName(), "\n";
}
