<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Phil\DonationsBundle\Infrastructure\Doctrine\DonationTables;
use PHPUnit\Framework\Assert;

/**
 * The tables of the gifts, new, on the server an environment variable names.
 */
final class Server
{
    private function __construct()
    {
    }

    public static function withTables(string $variable): Connection
    {
        $url = getenv($variable);

        if (!\is_string($url) || '' === $url) {
            Assert::markTestSkipped(\sprintf('Set %s to run this test against a real server (phil-dev services up).', $variable));
        }

        $connection = self::connect($url);
        self::drop($connection);

        foreach (DonationTables::configure(Schema::editor()->create(), $connection->getDatabasePlatform())->toSql($connection->getDatabasePlatform()) as $statement) {
            $connection->executeStatement($statement);
        }

        return $connection;
    }

    public static function connect(string $url): Connection
    {
        return DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
    }

    public static function drop(?Connection $connection): void
    {
        foreach ([DonationTables::PLEDGE, DonationTables::DONATION] as $table) {
            $connection?->executeStatement('DROP TABLE IF EXISTS '.$table);
        }
    }
}
