<?php

declare(strict_types=1);

/*
 * One racer of ServerTestCase: connects to the server, waits until the starting file exists, changes the space, and
 * prints "saved" or "refused".
 */

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Phil\Spaces\Exception\ConcurrentModification;
use Phil\Spaces\SpaceRef;
use Phil\Spaces\SpaceState;
use Phil\SpacesBundle\Infrastructure\Doctrine\DoctrineSpaceStore;
use Phil\SpacesBundle\Tests\Unit\Fixture\StoreContract;

// The monorepo's, or that of the package installed alone.
foreach ([dirname(__DIR__, 4).'/vendor/autoload.php', dirname(__DIR__, 2).'/vendor/autoload.php'] as $autoload) {
    if (is_file($autoload)) {
        require $autoload;

        break;
    }
}

$arguments = is_array($_SERVER['argv'] ?? null) ? array_map(static fn (mixed $argument): string => is_string($argument) ? $argument : '', array_values($_SERVER['argv'])) : [];
[, $url, $version, $name, $barrier] = [...$arguments, '', '', '', '', ''];
$connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
$store = new DoctrineSpaceStore(StoreContract::entityManager($connection));
$store->find(new SpaceRef('group', 'warm'));
$deadline = microtime(true) + 10.0;

while (!file_exists($barrier) && microtime(true) < $deadline) {
    usleep(500);
}

try {
    $store->save(new SpaceState(new SpaceRef('group', 'chess'), (int) $version + 1, tabOrder: [$name]), (int) $version);
    echo "saved\n";
} catch (ConcurrentModification) {
    echo "refused\n";
}
