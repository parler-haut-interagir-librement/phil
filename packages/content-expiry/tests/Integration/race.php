<?php

declare(strict_types=1);

/*
 * One of the requests of a race: it saves the record at the revision it is given once the barrier is there, and prints
 * what it got.
 *
 *     php race.php <database url> <revision> <reviewer> <barrier>
 */

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentExpiry\Dbal\DbalExpiryStore;
use Phil\ContentExpiry\Exception\ContentChanged;
use Phil\ContentExpiry\Record\ExpiryRecord;

$root = dirname(__DIR__, 2);
$monorepo = dirname($root, 2);
require (is_file($monorepo.'/vendor/autoload.php') ? $monorepo : $root).'/vendor/autoload.php';

/** @var list<string> $argv */
[, $url, $revision, $reviewer, $barrier] = $argv;
$connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
$connection->fetchOne('SELECT 1');
$store = new DbalExpiryStore($connection);

while (!is_file($barrier)) {
    usleep(200);
    clearstatcache();
}

try {
    // Inside a transaction, as a page that saves other things would.
    $store->atomically(static fn (): ExpiryRecord => $store->save(new ExpiryRecord(Publication::of(ContentReference::of('page', '1'), 'en'), revision: (int) $revision, reviewer: $reviewer)));
    echo 'saved';
} catch (ContentChanged) {
    echo 'changed';
}
