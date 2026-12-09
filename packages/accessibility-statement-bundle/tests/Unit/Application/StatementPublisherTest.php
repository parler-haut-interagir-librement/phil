<?php

declare(strict_types=1);

namespace Phil\AccessibilityStatementBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\AccessibilityCheck\AccessibilityChecker;
use Phil\AccessibilityStatement\Audit\AuditedPage;
use Phil\AccessibilityStatement\Audit\AuditResult;
use Phil\AccessibilityStatement\ConformanceStatus;
use Phil\AccessibilityStatement\StatementGenerator;
use Phil\AccessibilityStatement\StatementReader;
use Phil\AccessibilityStatementBundle\Application\Exception\PublicationRefused;
use Phil\AccessibilityStatementBundle\Application\StatementPublisher;
use Phil\AccessibilityStatementBundle\Application\StatementRegenerator;
use Phil\AccessibilityStatementBundle\Domain\Wording;
use Phil\AccessibilityStatementBundle\Tests\Unit\Fixture\FixedAudits;
use Phil\AccessibilityStatementBundle\Tests\Unit\Fixture\MemoryStatements;
use Phil\AccessibilityStatementBundle\Tests\Unit\Fixture\Statements;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(StatementPublisher::class)]
#[CoversClass(PublicationRefused::class)]
final class StatementPublisherTest extends TestCase
{
    public function testTheDraftIsTheVersionTheLatestAuditGives(): void
    {
        $statements = new MemoryStatements([StatementReader::fromArray(Statements::minimal())]);
        $draft = $this->publisher($statements, $this->audit())->draft();

        self::assertIsString($draft);
        $statement = StatementReader::fromJson($draft);
        self::assertSame([2, ConformanceStatus::Partial, '2026-11-08'], [$statement->version, $statement->status, $statement->publishedAt->format('Y-m-d')]);
        self::assertStringContainsString("\n    \"version\": 2,", $draft, 'pretty, for a person to read');
        self::assertStringContainsString('"published_at": "2026-11-08T12:00:00+00:00"', $draft);
        self::assertCount(1, $statements->statements, 'a draft publishes nothing');
    }

    public function testWithoutAnAuditTheDraftIsTheVersionInForceRenumberedAndDatedToday(): void
    {
        $statements = new MemoryStatements([StatementReader::fromArray(Statements::complete())]);

        foreach ([$this->publisher($statements, null), $this->publisher($statements, null, false)] as $publisher) {
            $draft = $publisher->draft();
            self::assertIsString($draft);
            $statement = StatementReader::fromJson($draft);
            self::assertSame([4, '2026-11-08T12:00:00+00:00', ConformanceStatus::Partial, 4], [$statement->version, $statement->publishedAt->format(\DATE_ATOM), $statement->status, \count($statement->nonConformities)]);
            self::assertStringContainsString('"entity": "Example Org"', $draft);
            self::assertStringContainsString('"fr": "le site example.com"', $draft);
            self::assertStringContainsString('Montréal', $draft, 'unicode kept as written');
            self::assertStringContainsString('"url": "/feedback"', $draft, 'slashes kept as written');
        }

        self::assertNull($this->publisher(new MemoryStatements(), $this->audit())->draft());
    }

    public function testTheDraftLeavesOutTheReviewOfTheVersionItCopies(): void
    {
        $statements = new MemoryStatements([StatementReader::fromArray([...Statements::minimal(), 'reviewed_at' => '2026-11-05'])]);
        $draft = $this->publisher($statements, null)->draft();

        self::assertIsString($draft);
        self::assertStringNotContainsString('reviewed_at', $draft);
        self::assertSame(2, $this->publisher($statements, null)->publish($draft)->version);
    }

    public function testAVersionThatDoesNotGoWithTheWordingIsRefused(): void
    {
        $statements = new MemoryStatements([StatementReader::fromArray(Statements::minimal())]);

        foreach ([
            [[...Statements::minimal(2), 'standard' => 'wcag-2.0'], 'The statement does not go with the wording of the page: CAN/ASC-EN 301 549:2024 requires WCAG 2.1 AA or more; the statement claims WCAG 2.0 AA.'],
            [[...Statements::minimal(2), 'framework' => 'en-301-549-v3.2.1'], 'The statement does not go with the wording of the page: The wording "aca" speaks of CAN/ASC-EN 301 549:2024, not of EN 301 549 V3.2.1.'],
        ] as [$document, $message]) {
            try {
                $this->publisher($statements, null, wording: Wording::Aca)->publish((string) json_encode($document));
                self::fail($message);
            } catch (PublicationRefused $publicationRefused) {
                self::assertSame($message, $publicationRefused->getMessage());
            }
        }

        self::assertCount(1, $statements->statements);
        self::assertSame(2, $this->publisher($statements, null, wording: Wording::Aca)->publish((string) json_encode(Statements::minimal(2)))->version);
    }

    public function testTheNextVersionIsPublished(): void
    {
        $statements = new MemoryStatements([StatementReader::fromArray(Statements::minimal())]);
        $published = $this->publisher($statements, null)->publish((string) json_encode(Statements::minimal(2)));

        self::assertSame(2, $published->version);
        self::assertSame($published, $statements->latest());
        self::assertSame(1, $this->publisher(new MemoryStatements(), null)->publish((string) json_encode(Statements::minimal()))->version, 'the first version when none is published');
    }

    public function testADocumentThatIsNotTheNextVersionIsRefusedWithItsReason(): void
    {
        $statements = new MemoryStatements([StatementReader::fromArray(Statements::minimal(2))]);

        foreach ([
            [$statements, (string) json_encode(Statements::minimal(2)), 'The version to publish is 3, not 2.'],
            [$statements, (string) json_encode(Statements::minimal(4)), 'The version to publish is 3, not 4.'],
            [$statements, '{"version": 3', 'The document does not read as a statement: The statement is not JSON: Syntax error'],
            [$statements, (string) json_encode(['version' => 3]), 'The document does not read as a statement: '],
            [new MemoryStatements([StatementReader::fromArray(Statements::minimal())], false), (string) json_encode(Statements::minimal(2)), 'The statement comes from the configuration: a new version is written there.'],
        ] as [$store, $document, $message]) {
            try {
                $this->publisher($store, null)->publish($document);
                self::fail($message);
            } catch (PublicationRefused $publicationRefused) {
                self::assertStringStartsWith($message, $publicationRefused->getMessage());
            }
        }

        self::assertCount(1, $statements->statements);
    }

    public function testTheReasonKeepsWhatCausedIt(): void
    {
        try {
            $this->publisher(new MemoryStatements([], false), null)->publish((string) json_encode(Statements::minimal()));
            self::fail('published');
        } catch (PublicationRefused $publicationRefused) {
            self::assertNotNull($publicationRefused->getPrevious());
        }

        try {
            $this->publisher(new MemoryStatements(), null)->publish('[');
            self::fail('published');
        } catch (PublicationRefused $publicationRefused) {
            self::assertNotNull($publicationRefused->getPrevious());
        }
    }

    private function publisher(MemoryStatements $statements, ?AuditResult $audit, bool $regenerates = true, Wording $wording = Wording::Wcag): StatementPublisher
    {
        // Noon in UTC, read on a clock of another time zone: the draft is dated in UTC.
        $clock = new MockClock('2026-11-08T07:00:00-05:00');

        return new StatementPublisher($statements, $clock, $regenerates ? new StatementRegenerator($statements, new FixedAudits($audit), new StatementGenerator(), $clock) : null, $wording);
    }

    private function audit(): AuditResult
    {
        return new AuditResult(new DateTimeImmutable('2026-11-07'), [new AuditedPage('home', new AccessibilityChecker()->checkHtml('<img src="/a.jpg">'))]);
    }
}
