<?php

declare(strict_types=1);

/*
 * One racer of ServerTupleStoreTestCase: connects to the server, waits until the starting file exists, then replaces the
 * parent of each object of the race by its own.
 */

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Phil\Resource\ResourceReference;
use Phil\ResourcePermissions\Dbal\DbalTupleStore;
use Phil\ResourcePermissions\RelationTuple;
use Phil\ResourcePermissions\Subject;
use Symfony\Component\Clock\NativeClock;

require dirname(__DIR__, 4).'/vendor/autoload.php';

[, $url, $parent, $barrier, $rounds] = $argv;
$connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
$connection->getServerVersion();
$store = new DbalTupleStore($connection, new NativeClock());

$deadline = microtime(true) + 10.0;

while (!file_exists($barrier) && microtime(true) < $deadline) {
    usleep(500);
}

for ($i = 0; $i < (int) $rounds; ++$i) {
    $object = ResourceReference::of('doc', 'race-'.$i);
    $store->replace($object, ['parent' => null], [new RelationTuple($object, 'parent', Subject::of(ResourceReference::of('folder', $parent)))]);
}
