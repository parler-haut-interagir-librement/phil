<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Application\Handler;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use Phil\PrivacyBundle\Application\Contract\AnonymizationRegister;
use Phil\PrivacyBundle\Application\Handler\RemindAnonymizationReassessmentsHandler;
use Phil\PrivacyBundle\Domain\AnonymizationRegister\AnonymizationEntry;
use Phil\PrivacyBundle\Infrastructure\Database\DbalAnonymizationRegister;
use Phil\PrivacyBundle\Infrastructure\Database\PrivacyTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(RemindAnonymizationReassessmentsHandler::class)]
final class RemindAnonymizationReassessmentsHandlerTest extends TestCase
{
    public function testEachDueReassessmentIsAWarningNamingTheLineOnly(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (PrivacyTables::configure(Schema::editor()->create(), null, [PrivacyTables::ANONYMIZATIONS])->toSql($connection->getDatabasePlatform()) as $statement) {
            $connection->executeStatement($statement);
        }

        $register = new DbalAnonymizationRegister($connection);
        $register->save(new AnonymizationEntry('0193a1b2-c3d4-7e5f-8a9b-000000000001', 'Orders of Jane Roe', 'Study', 'John Doe', 'Generalisation', new DateTimeImmutable('2025-01-01T00:00:00Z'), null, new DateTimeImmutable('2026-01-01T00:00:00Z'), new DateTimeImmutable('2025-01-01T00:00:00Z')));
        $register->save(new AnonymizationEntry('0193a1b2-c3d4-7e5f-8a9b-000000000002', 'Orders', 'Study', 'John Doe', 'Generalisation', new DateTimeImmutable('2025-01-01T00:00:00Z'), null, new DateTimeImmutable('2027-01-01T00:00:00Z'), new DateTimeImmutable('2025-01-01T00:00:00Z')));

        $log = new TestHandler();

        new RemindAnonymizationReassessmentsHandler($register, new MockClock('2026-06-01T00:00:00Z'), new Logger('privacy', [$log]))();

        self::assertCount(1, $log->getRecords());
        $record = $log->getRecords()[0];
        self::assertSame(Level::Warning, $record->level);
        self::assertSame('The re-identification risks of anonymized information {id} were to be reassessed on {due} (section 8 of the Regulation respecting the anonymization of personal information): reassess them, then record it with phil:privacy:anonymization --id={id} --reassessed=<date>.', $record->message);
        self::assertSame(['id' => '0193a1b2-c3d4-7e5f-8a9b-000000000001', 'due' => '2026-01-01T00:00:00+00:00'], $record->context);
    }

    public function testALineNeverAnalysedThatAStoreListsIsSkipped(): void
    {
        $register = self::createStub(AnonymizationRegister::class);
        $register->method('dueBy')->willReturn([
            new AnonymizationEntry('0193a1b2-c3d4-7e5f-8a9b-000000000003', 'Orders', 'Study', 'John Doe', '', null, null, null, new DateTimeImmutable('2025-01-01T00:00:00Z')),
            new AnonymizationEntry('0193a1b2-c3d4-7e5f-8a9b-000000000004', 'Orders', 'Study', 'John Doe', 'Generalisation', new DateTimeImmutable('2025-01-01T00:00:00Z'), null, new DateTimeImmutable('2026-01-01T00:00:00Z'), new DateTimeImmutable('2025-01-01T00:00:00Z')),
        ]);
        $log = new TestHandler();

        new RemindAnonymizationReassessmentsHandler($register, new MockClock('2026-06-01T00:00:00Z'), new Logger('privacy', [$log]))();

        self::assertSame(['0193a1b2-c3d4-7e5f-8a9b-000000000004'], array_map(static fn (LogRecord $record): mixed => $record->context['id'], $log->getRecords()));
    }
}
