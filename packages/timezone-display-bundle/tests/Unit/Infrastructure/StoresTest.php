<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Tests\Unit\Infrastructure;

use Closure;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Phil\TimezoneDisplayBundle\Application\Contract\AccountTimeZoneStoreInterface;
use Phil\TimezoneDisplayBundle\Infrastructure\Doctrine\DbalAccountTimeZoneStore;
use Phil\TimezoneDisplayBundle\Infrastructure\Doctrine\TimezoneDisplayTables;
use Phil\TimezoneDisplayBundle\Infrastructure\Memory\InMemoryAccountTimeZoneStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Both stores keep the same promises: a zone saved clears a refusal, a refusal keeps a zone, accounts stay apart, and
 * forgetting removes everything.
 */
#[CoversClass(InMemoryAccountTimeZoneStore::class)]
#[CoversClass(DbalAccountTimeZoneStore::class)]
#[CoversClass(TimezoneDisplayTables::class)]
final class StoresTest extends TestCase
{
    /**
     * @return iterable<string, array{Closure(): AccountTimeZoneStoreInterface}>
     */
    public static function stores(): iterable
    {
        yield 'memory' => [static fn (): AccountTimeZoneStoreInterface => new InMemoryAccountTimeZoneStore()];
        yield 'dbal' => [static fn (): AccountTimeZoneStoreInterface => new DbalAccountTimeZoneStore(self::sqlite())];
    }

    /**
     * @param Closure(): AccountTimeZoneStoreInterface $store
     */
    #[DataProvider('stores')]
    public function testAnAccountWithNothingKeptHasNoZoneAndDidNotDecline(Closure $store): void
    {
        $accounts = $store();

        self::assertNull($accounts->zoneOf('ada'));
        self::assertFalse($accounts->hasDeclined('ada'));
    }

    /**
     * @param Closure(): AccountTimeZoneStoreInterface $store
     */
    #[DataProvider('stores')]
    public function testASavedZoneComesBackAndReplacesTheFormer(Closure $store): void
    {
        $accounts = $store();
        $accounts->save('ada', new DateTimeZone('Europe/Paris'));
        $accounts->save('ada', new DateTimeZone('Asia/Calcutta'));

        self::assertSame('Asia/Calcutta', $accounts->zoneOf('ada')?->getName());
        self::assertFalse($accounts->hasDeclined('ada'));
    }

    /**
     * @param Closure(): AccountTimeZoneStoreInterface $store
     */
    #[DataProvider('stores')]
    public function testARefusalKeepsTheZoneAndASaveClearsTheRefusal(Closure $store): void
    {
        $accounts = $store();
        $accounts->decline('ada');

        self::assertTrue($accounts->hasDeclined('ada'));
        self::assertNull($accounts->zoneOf('ada'));

        $accounts->save('ada', new DateTimeZone('Europe/Paris'));
        $accounts->decline('ada');

        self::assertTrue($accounts->hasDeclined('ada'));
        self::assertSame('Europe/Paris', $accounts->zoneOf('ada')?->getName());

        $accounts->save('ada', new DateTimeZone('Asia/Tokyo'));

        self::assertFalse($accounts->hasDeclined('ada'));
    }

    /**
     * @param Closure(): AccountTimeZoneStoreInterface $store
     */
    #[DataProvider('stores')]
    public function testAccountsStayApartAndForgettingRemovesOneOnly(Closure $store): void
    {
        $accounts = $store();
        $accounts->save('ada', new DateTimeZone('Europe/Paris'));
        $accounts->decline('ada');
        $accounts->save('Ada', new DateTimeZone('Asia/Tokyo'));
        $accounts->decline('bob');

        $accounts->forget('ada');
        $accounts->forget('nobody');
        $accounts->save('carol', new DateTimeZone('Europe/Paris'));
        $accounts->save('bob', new DateTimeZone('Asia/Tokyo'));
        $accounts->save('carol', new DateTimeZone('Asia/Calcutta'));

        self::assertNull($accounts->zoneOf('ada'));
        self::assertFalse($accounts->hasDeclined('ada'));
        self::assertSame('Asia/Tokyo', $accounts->zoneOf('Ada')?->getName());
        self::assertFalse($accounts->hasDeclined('bob'));
        self::assertSame('Asia/Tokyo', $accounts->zoneOf('bob')?->getName());
        self::assertSame('Asia/Calcutta', $accounts->zoneOf('carol')?->getName());
    }

    public function testAZoneTheTzDatabaseNoLongerKnowsReadsAsNone(): void
    {
        $connection = self::sqlite();
        $connection->insert(TimezoneDisplayTables::ACCOUNTS, ['account' => 'ada', 'time_zone' => 'Mars/Olympus_Mons', 'declined' => 0]);

        self::assertNull(new DbalAccountTimeZoneStore($connection)->zoneOf('ada'));
    }

    public function testTheFirstRowOfAnAccountIsWrittenInsideTheApplicationsTransaction(): void
    {
        $connection = self::sqlite();
        $accounts = new DbalAccountTimeZoneStore($connection);

        $connection->transactional(static function () use ($accounts): void {
            $accounts->decline('ada');
            $accounts->save('ada', new DateTimeZone('Europe/Paris'));
        });

        self::assertSame([['account' => 'ada', 'time_zone' => 'Europe/Paris', 'declined' => 0]], $connection->fetchAllAssociative('SELECT account, time_zone, declined FROM '.TimezoneDisplayTables::ACCOUNTS));
    }

    private static function sqlite(): Connection
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $manager = $connection->createSchemaManager();

        foreach (TimezoneDisplayTables::configure(Schema::editor()->create(), $connection->getDatabasePlatform())->getTables() as $table) {
            $manager->createTable($table);
        }

        return $connection;
    }
}
