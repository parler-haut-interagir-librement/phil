<?php

declare(strict_types=1);

namespace Phil\AccessibilityStatementBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Phil\AccessibilityStatement\StatementReader;
use Phil\AccessibilityStatementBundle\Application\StatementReviewer;
use Phil\AccessibilityStatementBundle\Infrastructure\Console\ReviewCommand;
use Phil\AccessibilityStatementBundle\Infrastructure\Doctrine\DbalStatements;
use Phil\AccessibilityStatementBundle\Infrastructure\Doctrine\StatementTables;
use Phil\AccessibilityStatementBundle\Tests\Unit\Fixture\Statements;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(ReviewCommand::class)]
final class ReviewCommandTest extends TestCase
{
    private DbalStatements $statements;

    private CommandTester $tester;

    protected function setUp(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (StatementTables::configure(Schema::editor()->create())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        $this->statements = new DbalStatements($connection);
        $this->statements->add(StatementReader::fromArray(Statements::minimal()));

        $this->tester = new CommandTester(new ReviewCommand(new StatementReviewer($this->statements, new MockClock(new DateTimeImmutable('2026-12-10T15:00:00+00:00')))));
    }

    public function testAVersionIsReviewedNow(): void
    {
        self::assertSame(Command::SUCCESS, $this->tester->execute(['version' => '1']));
        self::assertStringContainsString('[OK] Version 1 of the accessibility statement was reviewed on 2026-12-10.', $this->tester->getDisplay());
        self::assertSame('2026-12-10T15:00:00+00:00', $this->statements->find(1)?->reviewedAt?->format(\DATE_ATOM));
        self::assertSame('phil:accessibility-statement:review', new ReviewCommand(new StatementReviewer($this->statements, new MockClock()))->getName());
    }

    public function testAReviewDoneEarlierIsRecordedOnItsDay(): void
    {
        self::assertSame(Command::SUCCESS, $this->tester->execute(['version' => '1', '--at' => '2026-12-02']));
        self::assertSame('2026-12-02T00:00:00+00:00', $this->statements->find(1)?->reviewedAt?->format(\DATE_ATOM), 'a date is midnight UTC');

        self::assertSame(Command::SUCCESS, $this->tester->execute(['version' => '1', '--at' => '2026-12-03T22:00:00-05:00']));
        self::assertSame('2026-12-04T03:00:00+00:00', $this->statements->find(1)?->reviewedAt?->format(\DATE_ATOM));
        self::assertStringContainsString('was reviewed on 2026-12-04.', $this->tester->getDisplay());

        self::assertSame(Command::SUCCESS, $this->tester->execute(['version' => '1', '--at' => '2026-12-05T00:00:00Z']));
        self::assertSame('2026-12-05T00:00:00+00:00', $this->statements->find(1)?->reviewedAt?->format(\DATE_ATOM));
    }

    /**
     * @param array<string, string> $input
     */
    #[DataProvider('invalidInputs')]
    public function testAnInvalidInputIsRefusedWithoutReviewing(array $input, string $message): void
    {
        self::assertSame(Command::INVALID, $this->tester->execute($input));
        self::assertStringContainsString($message, $this->tester->getDisplay());
        self::assertNull($this->statements->find(1)?->reviewedAt);
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function invalidInputs(): iterable
    {
        foreach (['0', '-1', '01', 'one', '1.0', ' 1', "1\n", '1234567890'] as $version) {
            yield 'version '.json_encode($version) => [['version' => $version], 'The version is a number from 1.'];
        }

        foreach (['yesterday', '2026-12-32', '2026-02-30', '2026-12-02T25:00:00+00:00', '2026-12-02 10:00:00', ' 2026-12-02', "2026-12-02\n", '2026-12-02T10:00:00+00:00 '] as $at) {
            yield 'moment '.json_encode($at) => [['version' => '1', '--at' => $at], 'The moment of the review is a date such as 2026-12-10, or 2026-12-10T14:00:00-05:00.'];
        }
    }

    public function testARefusalIsShown(): void
    {
        self::assertSame(Command::FAILURE, $this->tester->execute(['version' => '2']));
        self::assertStringContainsString('Version 2 of the statement is not kept in the table', $this->tester->getDisplay());

        self::assertSame(Command::FAILURE, $this->tester->execute(['version' => '1', '--at' => '2026-12-11']));
        self::assertStringContainsString('A review is recorded once it is done, not before.', $this->tester->getDisplay());

        self::assertSame(Command::FAILURE, $this->tester->execute(['version' => '1', '--at' => '2026-10-31']));
        self::assertStringContainsString('A version is reviewed after its publication.', $this->tester->getDisplay());
    }
}
