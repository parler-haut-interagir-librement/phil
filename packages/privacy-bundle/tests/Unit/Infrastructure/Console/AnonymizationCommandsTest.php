<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Infrastructure\Console;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\PrivacyBundle\Domain\AnonymizationRegister\AnonymizationEntry;
use Phil\PrivacyBundle\Infrastructure\Console\AnonymizationCommand;
use Phil\PrivacyBundle\Infrastructure\Console\AnonymizationsCommand;
use Phil\PrivacyBundle\Infrastructure\Database\DbalAnonymizationRegister;
use Phil\PrivacyBundle\Infrastructure\Database\PrivacyTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(AnonymizationCommand::class)]
#[CoversClass(AnonymizationsCommand::class)]
final class AnonymizationCommandsTest extends TestCase
{
    private DbalAnonymizationRegister $register;

    private MockClock $clock;

    #[Override]
    protected function setUp(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (PrivacyTables::configure(Schema::editor()->create(), null, [PrivacyTables::ANONYMIZATIONS])->toSql($connection->getDatabasePlatform()) as $statement) {
            $connection->executeStatement($statement);
        }

        $this->register = new DbalAnonymizationRegister($connection);
        $this->clock = new MockClock('2026-12-01 09:00:00', 'America/Toronto');
    }

    public function testANewLineWithoutAnAnalysisIsRecordedAsNotAnonymised(): void
    {
        $tester = $this->record(['--information' => 'Orders of 2025, by postal area', '--purposes' => 'Yearly sales study', '--supervisor' => 'Jane Roe, statistician']);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        $entry = $this->register->all()[0];
        self::assertSame('Orders of 2025, by postal area', $entry->information);
        self::assertSame('Yearly sales study', $entry->purposes);
        self::assertSame('Jane Roe, statistician', $entry->supervisor);
        self::assertSame('', $entry->techniques);
        self::assertNull($entry->nextReassessmentAt);
        self::assertEquals($this->clock->now(), $entry->recordedAt);
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-/', $entry->id);
        self::assertSame(\sprintf("Line %s recorded, not anonymized: until the analysis of the re-identification risks is recorded (section 7), the information stays personal. Record it with phil:privacy:anonymization --id=%s --techniques=… --analysed=<date>.\n", $entry->id, $entry->id), $tester->getDisplay());
    }

    public function testTheAnalysisSetsTheNextReassessmentAfterTheConfiguredPeriod(): void
    {
        $id = $this->line();

        $tester = $this->record(['--id' => $id, '--techniques' => 'Generalisation; groups under 10 suppressed', '--analysed' => '2026-11-20']);

        $entry = $this->register->find($id);
        self::assertNotNull($entry);
        self::assertSame('Orders', $entry->information);
        self::assertSame('Study', $entry->purposes);
        self::assertSame('Jane Roe', $entry->supervisor);
        self::assertSame('Generalisation; groups under 10 suppressed', $entry->techniques);
        self::assertEquals(new DateTimeImmutable('2026-11-20', $this->clock->now()->getTimezone()), $entry->analysedAt);
        self::assertEquals(new DateTimeImmutable('2027-05-20', $this->clock->now()->getTimezone()), $entry->nextReassessmentAt);
        self::assertSame(\sprintf("Line %s recorded, anonymized; next reassessment on 2027-05-20 (section 8).\n", $id), $tester->getDisplay());
    }

    public function testAReassessmentStartsTheNextPeriodFromItself(): void
    {
        $id = $this->line();
        $this->record(['--id' => $id, '--techniques' => 'Generalisation', '--analysed' => '2025-01-01']);

        $this->record(['--id' => $id, '--reassessed' => '2026-11-30']);

        $entry = $this->register->find($id);
        self::assertNotNull($entry);
        self::assertEquals(new DateTimeImmutable('2025-01-01', $this->clock->now()->getTimezone()), $entry->analysedAt);
        self::assertEquals(new DateTimeImmutable('2026-11-30', $this->clock->now()->getTimezone()), $entry->reassessedAt);
        self::assertEquals(new DateTimeImmutable('2027-05-30', $this->clock->now()->getTimezone()), $entry->nextReassessmentAt);
    }

    public function testANewAnalysisReplacesTheOldOneAndAReassessmentGivenWithItStartsThePeriod(): void
    {
        $id = $this->line();
        $this->record(['--id' => $id, '--techniques' => 'Generalisation', '--analysed' => '2025-01-01', '--reassessed' => '2025-06-01']);

        $this->record(['--id' => $id, '--information' => 'Orders and returns', '--supervisor' => 'John Doe', '--analysed' => '2026-01-10', '--reassessed' => '2026-02-01']);

        $entry = $this->register->find($id);
        self::assertNotNull($entry);
        self::assertSame('Orders and returns', $entry->information);
        self::assertSame('John Doe', $entry->supervisor);
        self::assertEquals(new DateTimeImmutable('2026-01-10', $this->clock->now()->getTimezone()), $entry->analysedAt);
        self::assertEquals(new DateTimeImmutable('2026-02-01', $this->clock->now()->getTimezone()), $entry->reassessedAt);
        self::assertEquals(new DateTimeImmutable('2026-08-01', $this->clock->now()->getTimezone()), $entry->nextReassessmentAt);
    }

    public function testAnEmptyOptionKeepsTheValueOfTheLine(): void
    {
        $id = $this->line();

        $tester = $this->record(['--id' => $id, '--information' => '', '--analysed' => '']);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        $entry = $this->register->find($id);
        self::assertNotNull($entry);
        self::assertSame('Orders', $entry->information);
        self::assertNull($entry->analysedAt);
    }

    public function testAnUpdateWithoutANewAnalysisKeepsTheDateSet(): void
    {
        $id = $this->line();
        $this->record(['--id' => $id, '--techniques' => 'Generalisation', '--analysed' => '2026-11-20', '--next-reassessment' => '2027-01-15']);

        $tester = $this->record(['--id' => $id, '--purposes' => 'Yearly sales study and pricing']);

        $entry = $this->register->find($id);
        self::assertNotNull($entry);
        self::assertSame('Yearly sales study and pricing', $entry->purposes);
        self::assertSame('Generalisation', $entry->techniques);
        self::assertEquals(new DateTimeImmutable('2027-01-15', $this->clock->now()->getTimezone()), $entry->nextReassessmentAt);
        self::assertStringContainsString('next reassessment on 2027-01-15', $tester->getDisplay());
    }

    public function testALineWhoseReassessmentHasComeSaysSo(): void
    {
        $id = $this->line();

        $tester = $this->record(['--id' => $id, '--techniques' => 'Generalisation', '--analysed' => '2024-01-01']);

        self::assertSame(\sprintf("Line %s recorded; its reassessment was due on 2024-07-01 (section 8).\n", $id), $tester->getDisplay());
    }

    public function testAnUnknownLineFails(): void
    {
        $tester = $this->record(['--id' => '0193a1b2-c3d4-7e5f-8a9b-000000000009', '--purposes' => 'Study']);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertSame("No line of the register of anonymizations has that identifier.\n", $tester->getDisplay());
        self::assertSame([], $this->register->all());
    }

    public function testAnIncompleteLineIsRefused(): void
    {
        $tester = $this->record(['--information' => 'Orders', '--purposes' => 'Study']);

        self::assertSame(Command::INVALID, $tester->getStatusCode());
        self::assertStringContainsString('names the qualified person who supervises the process', $tester->getDisplay());
        self::assertSame([], $this->register->all());
    }

    public function testABadDateIsRefused(): void
    {
        $id = $this->line();

        $tester = $this->record(['--id' => $id, '--techniques' => 'Generalisation', '--analysed' => 'not a date']);

        self::assertSame(Command::INVALID, $tester->getStatusCode());
        self::assertSame("--analysed is a date, such as 2026-11-20 or \"2026-11-20 14:30\".\n", $tester->getDisplay());
    }

    public function testTheRegisterIsATableWithTheStatusOfEachLine(): void
    {
        $id = $this->line();
        $this->record(['--id' => $id, '--techniques' => "Generalisation | suppression\nof small groups", '--analysed' => '2026-11-20']);

        $tester = new CommandTester(new AnonymizationsCommand($this->register, $this->clock));
        $tester->execute([]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        $lines = explode("\n", trim($tester->getDisplay()));
        self::assertSame('| Identifier | Information | Purposes (s. 3) | Supervisor (s. 4) | Techniques and measures (s. 6) | Analysed (s. 7) | Reassessed (s. 8) | Next reassessment | Status | Recorded |', $lines[0]);
        self::assertSame('|---|---|---|---|---|---|---|---|---|---|', $lines[1]);
        self::assertSame(\sprintf('| %s | Orders | Study | Jane Roe | Generalisation \| suppression<br>of small groups | 2026-11-20T05:00:00+00:00 |  | 2027-05-20T04:00:00+00:00 | anonymised | 2026-12-01T14:00:00+00:00 |', $id), $lines[2]);
        self::assertCount(3, $lines);
    }

    public function testTheRegisterInJson(): void
    {
        $this->record(['--information' => 'Commandes / retours', '--purposes' => 'Étude', '--supervisor' => 'Jane Roe']);
        $ids = array_map(static fn (AnonymizationEntry $entry): string => $entry->id, $this->register->all());
        $id = $ids[0];

        $tester = new CommandTester(new AnonymizationsCommand($this->register, $this->clock));
        $tester->execute(['--format' => 'json']);

        self::assertSame([[
            'id' => $id,
            'information' => 'Commandes / retours',
            'purposes' => 'Étude',
            'supervisor' => 'Jane Roe',
            'techniques' => '',
            'analysed_at' => null,
            'reassessed_at' => null,
            'next_reassessment_at' => null,
            'status' => 'not_anonymised',
            'recorded_at' => '2026-12-01T14:00:00+00:00',
        ]], json_decode($tester->getDisplay(), true, flags: \JSON_THROW_ON_ERROR));
        self::assertStringContainsString("\n    ", $tester->getDisplay());
        self::assertStringContainsString('"Commandes / retours"', $tester->getDisplay());
        self::assertStringContainsString('"Étude"', $tester->getDisplay());
    }

    public function testDueListsOnlyTheReassessmentsThatHaveComeAndFailsWithOne(): void
    {
        $due = $this->line();
        $this->record(['--id' => $due, '--techniques' => 'Generalisation', '--analysed' => '2024-01-01']);
        $fine = $this->line();
        $this->record(['--id' => $fine, '--techniques' => 'Generalisation', '--analysed' => '2026-11-01']);
        $tester = new CommandTester(new AnonymizationsCommand($this->register, $this->clock));

        $tester->execute(['--due' => true, '--format' => 'json']);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertSame([$due], array_column((array) json_decode($tester->getDisplay(), true, flags: \JSON_THROW_ON_ERROR), 'id'));
    }

    public function testDueSucceedsWhenNothingIsDue(): void
    {
        $tester = new CommandTester(new AnonymizationsCommand($this->register, $this->clock));

        $tester->execute(['--due' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertCount(2, explode("\n", trim($tester->getDisplay())));
    }

    public function testAnUnknownFormatIsRefused(): void
    {
        $tester = new CommandTester(new AnonymizationsCommand($this->register, $this->clock));

        $tester->execute(['--format' => 'csv']);

        self::assertSame(Command::INVALID, $tester->getStatusCode());
        self::assertSame("The format is markdown or json.\n", $tester->getDisplay());
    }

    /**
     * @param array<string, string> $options
     */
    private function record(array $options): CommandTester
    {
        $tester = new CommandTester(new AnonymizationCommand($this->register, $this->clock, 'P6M'));
        $tester->execute($options);

        return $tester;
    }

    private function line(): string
    {
        $this->record(['--information' => 'Orders', '--purposes' => 'Study', '--supervisor' => 'Jane Roe']);
        $ids = array_map(static fn (AnonymizationEntry $entry): string => $entry->id, $this->register->all());

        $last = end($ids);

        return false === $last ? '' : $last;
    }
}
