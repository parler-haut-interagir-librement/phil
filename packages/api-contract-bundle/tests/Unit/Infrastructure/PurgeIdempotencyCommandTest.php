<?php

declare(strict_types=1);

namespace Phil\ApiContractBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Phil\ApiContractBundle\Infrastructure\Console\PurgeIdempotencyCommand;
use Phil\Idempotency\IdempotencyKey;
use Phil\Idempotency\IdempotencyRecord;
use Phil\Idempotency\IdempotencyScope;
use Phil\Idempotency\PayloadFingerprint;
use Phil\Idempotency\Store\DbalIdempotencyStore;
use Phil\Idempotency\Store\IdempotencyTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(PurgeIdempotencyCommand::class)]
final class PurgeIdempotencyCommandTest extends TestCase
{
    public function testTheExpiredKeysAreDeletedAndTheOthersKept(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (IdempotencyTable::configure(Schema::editor()->create())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        $clock = new MockClock('2027-01-01 12:00:00 UTC');
        $store = new DbalIdempotencyStore($connection, $clock);
        $scope = IdempotencyScope::of('caller:ada');

        foreach (['one' => '12:10', 'two' => '12:20', 'three' => '14:00'] as $key => $until) {
            $store->reserve($scope, IdempotencyKey::fromString($key), PayloadFingerprint::ofParts($key), new DateTimeImmutable('2027-01-01 '.$until.':00 UTC'));
        }

        $clock->modify('+1 hour');
        $tester = new CommandTester(new PurgeIdempotencyCommand($store));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame('Expired idempotency keys deleted: 2.', trim($tester->getDisplay()));
        self::assertEquals(1, $connection->fetchOne('SELECT COUNT(*) FROM '.IdempotencyTable::NAME));
        self::assertInstanceOf(IdempotencyRecord::class, $store->find($scope, IdempotencyKey::fromString('three')));

        $tester->execute([]);
        self::assertSame('Expired idempotency keys deleted: 0.', trim($tester->getDisplay()));
    }
}
