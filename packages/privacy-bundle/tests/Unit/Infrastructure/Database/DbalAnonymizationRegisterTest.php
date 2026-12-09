<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Infrastructure\Database;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Name\UnqualifiedName;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\PrivacyBundle\Domain\AnonymizationRegister\AnonymizationEntry;
use Phil\PrivacyBundle\Infrastructure\Database\DbalAnonymizationRegister;
use Phil\PrivacyBundle\Infrastructure\Database\PrivacyTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DbalAnonymizationRegister::class)]
#[CoversClass(PrivacyTables::class)]
final class DbalAnonymizationRegisterTest extends TestCase
{
    private DbalAnonymizationRegister $register;

    #[Override]
    protected function setUp(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (PrivacyTables::configure(Schema::editor()->create(), null, [PrivacyTables::ANONYMIZATIONS])->toSql($connection->getDatabasePlatform()) as $statement) {
            $connection->executeStatement($statement);
        }

        $this->register = new DbalAnonymizationRegister($connection);
    }

    public function testTheTableHoldsOneRowPerLineFoundByItsNextReassessment(): void
    {
        $table = PrivacyTables::configure(Schema::editor()->create(), null, [PrivacyTables::ANONYMIZATIONS])->getTable(PrivacyTables::ANONYMIZATIONS);

        self::assertSame(['id'], array_map(static fn (UnqualifiedName $name): string => $name->toString(), $table->getPrimaryKeyConstraint()?->getColumnNames() ?? []));
        self::assertSame(36, $table->getColumn('id')->getLength());
        self::assertSame(255, $table->getColumn('supervisor')->getLength());
        self::assertSame(Types::TEXT, $table->getColumn('techniques')->getTypeName());
        self::assertTrue($table->getColumn('information')->getNotnull());
        self::assertFalse($table->getColumn('analysed_at')->getNotnull());
        self::assertFalse($table->getColumn('reassessed_at')->getNotnull());
        self::assertFalse($table->getColumn('next_reassessment_at')->getNotnull());
        self::assertTrue($table->getColumn('recorded_at')->getNotnull());
        self::assertSame(Types::DATETIME_UTC_IMMUTABLE, $table->getColumn('next_reassessment_at')->getTypeName());
        self::assertTrue($table->hasIndex('idx_phil_privacy_anonymization_next'));
    }

    public function testALineIsReadBackInUtcAndReplacedByItsUpdate(): void
    {
        $line = $this->line('0193a1b2-c3d4-7e5f-8a9b-000000000001', null, null, '2026-11-01T10:00:00-05:00');
        $this->register->save($line);

        self::assertNull($this->register->find('0193a1b2-c3d4-7e5f-8a9b-000000000002'));
        $read = $this->register->find($line->id);
        self::assertNotNull($read);
        self::assertSame('2026-11-01T15:00:00+00:00', $read->recordedAt->format(\DATE_ATOM));
        self::assertNull($read->analysedAt);
        self::assertNull($read->reassessedAt);
        self::assertNull($read->nextReassessmentAt);

        $analysed = new AnonymizationEntry($line->id, 'Orders, by area', 'Study', 'Jane Roe', 'Generalisation', new DateTimeImmutable('2026-11-20T00:00:00Z'), new DateTimeImmutable('2026-11-25T00:00:00Z'), new DateTimeImmutable('2027-11-25T00:00:00Z'), new DateTimeImmutable('2026-11-26T00:00:00Z'));
        $this->register->save($analysed);
        $this->register->save($analysed);

        self::assertEquals([$analysed], $this->register->all());
    }

    public function testAnUpdateOfALineThatExistsInsertsNothing(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (PrivacyTables::configure(Schema::editor()->create(), null, [PrivacyTables::ANONYMIZATIONS])->toSql($connection->getDatabasePlatform()) as $statement) {
            $connection->executeStatement($statement);
        }

        $register = new DbalAnonymizationRegister($connection);
        $line = $this->line('0193a1b2-c3d4-7e5f-8a9b-000000000001', null, null, '2026-11-01T10:00:00Z');
        $register->save($line);
        // A refused insert would abort the transaction around the save on PostgreSQL.
        $connection->executeStatement('CREATE TRIGGER no_insert BEFORE INSERT ON '.PrivacyTables::ANONYMIZATIONS." BEGIN SELECT RAISE(ABORT, 'insert refused'); END");

        $register->save(new AnonymizationEntry($line->id, 'Orders, by area', 'Study', 'Jane Roe', '', null, null, null, $line->recordedAt));

        self::assertSame('Orders, by area', $register->find($line->id)?->information);
    }

    public function testTheRegisterListsTheOldestFirstAndTheDueTheMostOverdueFirst(): void
    {
        $late = $this->line('0193a1b2-c3d4-7e5f-8a9b-000000000003', '2026-01-01T00:00:00Z', '2026-06-01T00:00:00Z', '2026-01-02T00:00:00Z');
        $later = $this->line('0193a1b2-c3d4-7e5f-8a9b-000000000002', '2026-01-01T00:00:00Z', '2026-03-01T00:00:00Z', '2026-01-03T00:00:00Z');
        $notYet = $this->line('0193a1b2-c3d4-7e5f-8a9b-000000000001', '2026-01-01T00:00:00Z', '2027-01-01T00:00:00Z', '2026-01-04T00:00:00Z');
        $none = $this->line('0193a1b2-c3d4-7e5f-8a9b-000000000004', null, null, '2026-01-01T00:00:00Z');

        foreach ([$later, $notYet, $late, $none] as $line) {
            $this->register->save($line);
        }

        self::assertSame([$none->id, $late->id, $later->id, $notYet->id], array_map(static fn (AnonymizationEntry $entry): string => $entry->id, $this->register->all()));
        self::assertSame([$later->id, $late->id], array_map(static fn (AnonymizationEntry $entry): string => $entry->id, $this->register->dueBy(new DateTimeImmutable('2026-06-01T00:00:00Z'))));
        self::assertSame([$later->id], array_map(static fn (AnonymizationEntry $entry): string => $entry->id, $this->register->dueBy(new DateTimeImmutable('2026-05-31T23:59:59Z'))));
    }

    private function line(string $id, ?string $analysed, ?string $next, string $recorded): AnonymizationEntry
    {
        return new AnonymizationEntry(
            $id,
            'Orders of 2025, by postal area',
            'Yearly sales study',
            'Jane Roe, statistician',
            null === $analysed ? '' : 'Generalisation to the postal area',
            null === $analysed ? null : new DateTimeImmutable($analysed),
            null,
            null === $next ? null : new DateTimeImmutable($next),
            new DateTimeImmutable($recorded),
        );
    }
}
