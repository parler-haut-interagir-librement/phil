<?php

declare(strict_types=1);

namespace Phil\AccessibilityStatementBundle\Tests\Unit\Application;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Phil\AccessibilityStatement\StatementReader;
use Phil\AccessibilityStatementBundle\Application\Exception\ReviewRefused;
use Phil\AccessibilityStatementBundle\Application\StatementReviewer;
use Phil\AccessibilityStatementBundle\Infrastructure\Config\ConfiguredStatements;
use Phil\AccessibilityStatementBundle\Infrastructure\Doctrine\DbalStatements;
use Phil\AccessibilityStatementBundle\Infrastructure\Doctrine\StatementTables;
use Phil\AccessibilityStatementBundle\Tests\Unit\Fixture\Statements;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(StatementReviewer::class)]
#[CoversClass(ReviewRefused::class)]
final class StatementReviewerTest extends TestCase
{
    private DbalStatements $statements;

    private MockClock $clock;

    protected function setUp(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (StatementTables::configure(Schema::editor()->create())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        $this->statements = new DbalStatements($connection);
        $this->statements->add(StatementReader::fromArray(Statements::minimal()));

        $this->clock = new MockClock(new DateTimeImmutable('2026-12-10T10:00:00', new DateTimeZone('America/Toronto')));
    }

    public function testAVersionIsReviewedNowInUtc(): void
    {
        $reviewed = new StatementReviewer($this->statements, $this->clock)->review(1);

        self::assertSame('2026-12-10T15:00:00+00:00', $reviewed->reviewedAt?->format(\DATE_ATOM));
        self::assertSame('2026-12-10T15:00:00+00:00', $this->statements->find(1)?->reviewedAt?->format(\DATE_ATOM));
    }

    public function testAReviewDoneEarlierIsRecordedAtItsMomentInUtc(): void
    {
        $reviewer = new StatementReviewer($this->statements, $this->clock);

        self::assertSame('2026-12-02T03:00:00+00:00', $reviewer->review(1, new DateTimeImmutable('2026-12-01T22:00:00-05:00'))->reviewedAt?->format(\DATE_ATOM));
        self::assertSame('2026-12-10T15:00:00+00:00', $reviewer->review(1, $this->clock->now())->reviewedAt?->format(\DATE_ATOM), 'a review at this very moment');
    }

    public function testAReviewStillToComeIsRefused(): void
    {
        try {
            new StatementReviewer($this->statements, $this->clock)->review(1, new DateTimeImmutable('2026-12-10T15:00:01+00:00'));
            self::fail('A review still to come was recorded.');
        } catch (ReviewRefused $reviewRefused) {
            self::assertSame('A review is recorded once it is done, not before.', $reviewRefused->getMessage());
        }

        self::assertNull($this->statements->find(1)?->reviewedAt);
    }

    public function testTheStatementOfTheConfigurationIsReviewedThere(): void
    {
        try {
            new StatementReviewer(new ConfiguredStatements(Statements::minimal()), $this->clock)->review(1);
            self::fail('A statement of the configuration was reviewed.');
        } catch (ReviewRefused $reviewRefused) {
            self::assertSame('The statement comes from the configuration: its review is written there, as reviewed_at.', $reviewRefused->getMessage());
        }
    }
}
