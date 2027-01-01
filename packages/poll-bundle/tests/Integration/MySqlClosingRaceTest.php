<?php

declare(strict_types=1);

namespace Phil\PollBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\PollBundle\Application\Polls;
use Phil\PollBundle\Infrastructure\Doctrine\DoctrinePollRepository;
use Phil\Resource\ResourceReference;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/**
 * The race on MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`.
 */
#[CoversClass(Polls::class)]
#[CoversClass(DoctrinePollRepository::class)]
final class MySqlClosingRaceTest extends ClosingRaceTestCase
{
    #[Override]
    protected function connect(): Connection
    {
        $url = getenv('PHIL_TEST_MYSQL_URL');

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped('Set PHIL_TEST_MYSQL_URL to run this test against a real server.');
        }

        return DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
    }

    /**
     * Under REPEATABLE READ, the transaction does not see the ballot committed since it began, yet its own ballot takes
     * the latest revision: kept, the count would miss a ballot until the poll next changes.
     */
    public function testACountThatMissesABallotOfAnotherRequestIsNotKept(): void
    {
        [$voter, $manager] = $this->requests(new ArrayAdapter());
        $poll = $manager->create($this->draft(false), self::boss());
        $connection = $this->voterConnection();

        if ($connection->getDatabasePlatform() instanceof MariaDBPlatform) {
            // On by default since 11.6.2, it ends such a transaction with an error; the earlier releases go on as MySQL does.
            $connection->executeStatement('SET SESSION innodb_snapshot_isolation = OFF');
        }

        $connection->beginTransaction();
        self::assertSame(0, $voter->turnout($poll->id));
        $manager->cast($poll->id, self::bob(), ['a']);
        $voter->cast($poll->id, ResourceReference::of('user', 'cid'), ['a']);
        self::assertSame(1, $voter->results($poll->id)->ballots);
        $connection->commit();

        self::assertSame(2, $voter->results($poll->id)->ballots);
    }
}
