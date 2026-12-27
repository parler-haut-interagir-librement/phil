<?php

declare(strict_types=1);

/*
 * One racer of ServerTestCase: connects to the server, waits until the starting file exists, recognizes a member as the
 * bundle does, and prints the points moved and the serial votes found.
 */

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Phil\Reputation\Event\SerialVotingDetected;
use Phil\ReputationBundle\Application\NoMemberLocks;
use Phil\ReputationBundle\Infrastructure\Doctrine\DbalLedgerTransaction;
use Phil\ReputationBundle\Infrastructure\Doctrine\DbalReputationStore;
use Phil\ReputationBundle\Infrastructure\Lock\SymfonyMemberLocks;
use Phil\ReputationBundle\Tests\Unit\Fixture\StoreContract;
use Phil\ReputationBundle\Tests\Unit\Fixture\World;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;

// The monorepo's, or that of the package installed alone.
foreach ([dirname(__DIR__, 4).'/vendor/autoload.php', dirname(__DIR__, 2).'/vendor/autoload.php'] as $autoload) {
    if (is_file($autoload)) {
        require $autoload;

        break;
    }
}

$arguments = is_array($_SERVER['argv'] ?? null) ? array_map(static fn (mixed $argument): string => is_string($argument) ? $argument : '', array_values($_SERVER['argv'])) : [];
[, $url, $barrier, $locks, $by, $member, $subject] = [...$arguments, '', '', '', '', '', '', ''];
$connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
$store = new DbalReputationStore($connection, StoreContract::PREFIX);
$store->entriesOf('warm');
$world = new World($store, locks: 'locked' === $locks ? new SymfonyMemberLocks(new LockFactory(new FlockStore())) : new NoMemberLocks(), transaction: new DbalLedgerTransaction($connection));
$deadline = microtime(true) + 10.0;

while (!file_exists($barrier) && microtime(true) < $deadline) {
    usleep(500);
}

$change = $world->recognitions->recognize('helpful', $by, $member, $subject);
echo $change?->delta() ?? 0, ' ', count(array_keys($world->dispatcher->classes(), SerialVotingDetected::class, true)), "\n";
