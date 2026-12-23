<?php

declare(strict_types=1);

/*
 * One import of the concurrency tests, in a process of its own: it loads the autoloader it is given, waits for the
 * instant every import starts at, then asks for a unit on a connection of its own and prints its identifier.
 *
 *     php importer.php <autoload.php> <database URL> <organization> <name of the unit> <start, microseconds>
 */

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Phil\OrganizationsBundle\Domain\ValueObject\OrganizationId;
use Phil\OrganizationsBundle\Infrastructure\Dbal\DbalOrganizationStore;
use Phil\OrganizationsBundle\Tests\Fixtures\Stage;

$arguments = is_array($_SERVER['argv'] ?? null) ? array_map(static fn (mixed $argument): string => is_string($argument) ? $argument : '', $_SERVER['argv']) : [];
[, $autoload, $url, $organization, $name, $start] = $arguments + array_fill(0, 6, '');

require $autoload;

$connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
$stage = new Stage(new DbalOrganizationStore($connection));
$connection->executeQuery('SELECT 1');

while (hrtime(true) / 1000 < (int) $start) {
    usleep(100);
}

echo $stage->units->findOrCreate(OrganizationId::fromString($organization), Stage::member('ann'), $name)->id->value;
