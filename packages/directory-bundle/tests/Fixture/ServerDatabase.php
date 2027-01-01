<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Fixture;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use PHPUnit\Framework\Assert;

/**
 * An empty database of its own on the real server a variable of the environment names, for a test that creates the
 * tables of a whole application while the other tests of the package use theirs on the same server.
 */
final class ServerDatabase
{
    /**
     * @return string the URL of the database, dropped and created again
     */
    public static function fresh(string $variable, string $purpose): string
    {
        $url = getenv($variable);

        if (!\is_string($url) || '' === $url) {
            Assert::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $variable));
        }

        // The tests' account of MySQL creates databases of this prefix only.
        $name = 'phil_test_directory_'.$purpose.'_'.hash('xxh32', $url);
        $connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $connection->executeStatement('DROP DATABASE IF EXISTS '.$name);
        $connection->executeStatement('CREATE DATABASE '.$name);
        $connection->close();

        return preg_replace('~^([a-z]+://[^/]+/)[^?]*~', '$1'.$name, $url) ?? $url;
    }
}
