<?php

declare(strict_types=1);

namespace Phil\EasyReadBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Override;
use Phil\EasyRead\Audience;
use Phil\EasyRead\ContentRef;
use Phil\EasyRead\EasyRead;
use Phil\EasyRead\InMemoryEasyReadStore;
use Phil\EasyRead\Level;
use Phil\EasyRead\ReviewerRole;
use Phil\EasyReadBundle\Infrastructure\Privacy\EasyReadPrivacy;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(EasyReadPrivacy::class)]
final class EasyReadPrivacyTest extends TestCase
{
    private EasyRead $easyRead;

    private EasyReadPrivacy $privacy;

    private string $reviewed;

    private string $withdrawn;

    #[Override]
    protected function setUp(): void
    {
        $this->easyRead = new EasyRead(new InMemoryEasyReadStore(), new MockClock(new DateTimeImmutable('2026-06-01 12:00:00 UTC')));
        $this->privacy = new EasyReadPrivacy($this->easyRead, 'club_');
        $page = new ContentRef('page', '7');
        $audience = new Audience('Parents', ['Phrases longues']);

        $this->reviewed = $this->easyRead->draft('léa', $page, 'r1', Level::PlainLanguage, 'fr', $audience, 'Lisez la lettre.')->id;
        $this->easyRead->revise('bob', $this->reviewed, 'Lisez la lettre, merci.');
        $this->easyRead->submit($this->reviewed);
        $this->easyRead->review('zoé', $this->reviewed, ReviewerRole::Panel, true, 'Plus court.');
        $this->easyRead->review('ana', $this->reviewed, ReviewerRole::Editor, false, 'Trop poli.');

        $this->withdrawn = $this->easyRead->draft('ana', $page, 'r1', Level::PlainLanguage, 'en', $audience, 'Read the letter.')->id;
        $this->easyRead->withdraw('léa', $this->withdrawn, 'Not needed.');
    }

    public function testTheModule(): void
    {
        self::assertSame('easy_read', $this->privacy->module()->value);
    }

    public function testTheExportGivesTheMembersVersionsWithoutNamingTheOthers(): void
    {
        $export = $this->privacy->export(DataSubject::fromString('ana'));

        self::assertSame(['versions'], array_keys($export));
        self::assertIsArray($export['versions']);
        self::assertCount(2, $export['versions']);
        [$reviewed, $written] = $export['versions'];
        self::assertIsArray($reviewed);
        self::assertIsArray($written);
        self::assertSame($this->reviewed, $reviewed['id']);
        self::assertNull($reviewed['author']);
        self::assertNull($reviewed['revised_by']);
        self::assertNull($reviewed['withdrawn_by']);
        self::assertSame('Lisez la lettre, merci.', $reviewed['text']);
        self::assertIsArray($reviewed['reviews']);
        self::assertSame([[null, 'Plus court.'], ['ana', 'Trop poli.']], $this->reviewersAndComments($reviewed['reviews']));
        self::assertSame($this->withdrawn, $written['id']);
        self::assertSame('ana', $written['author']);
        self::assertNull($written['withdrawn_by']);
        self::assertSame('Not needed.', $written['withdrawal_reason']);
    }

    public function testTheExportNamesTheMemberInEveryRole(): void
    {
        $export = $this->privacy->export(DataSubject::fromString('léa'));

        self::assertIsArray($export['versions']);
        [$written, $withdrawn] = $export['versions'];
        self::assertIsArray($written);
        self::assertIsArray($withdrawn);
        self::assertSame('léa', $written['author']);
        self::assertNull($written['revised_by']);
        self::assertSame('léa', $withdrawn['withdrawn_by']);
        $revised = $this->privacy->export(DataSubject::fromString('bob'))['versions'] ?? null;
        self::assertIsArray($revised);
        self::assertIsArray($revised[0]);
        self::assertSame('bob', $revised[0]['revised_by']);
    }

    public function testAMemberWithNothingExportsNothing(): void
    {
        self::assertSame([], $this->privacy->export(DataSubject::fromString('yan')));
        self::assertSame([], $this->privacy->export(DataSubject::fromString('yan@example.org')));
    }

    public function testTheErasureTakesTheNameOffAndReportsTheSameEachTime(): void
    {
        $report = $this->privacy->erase(DataSubject::fromString('ana'));

        self::assertSame('easy_read', $report->module->value);
        self::assertSame([
            'club_version.author' => ErasureEffect::Redacted,
            'club_version.revised_by' => ErasureEffect::Redacted,
            'club_version.withdrawn_by' => ErasureEffect::Redacted,
            'club_review.reviewer' => ErasureEffect::Redacted,
        ], $report->effects);
        self::assertSame([], $this->easyRead->exportOf('ana'));
        self::assertNull($this->easyRead->version($this->withdrawn)->author);
        self::assertSame('léa', $this->easyRead->version($this->withdrawn)->withdrawnBy);
        self::assertEquals($report, $this->privacy->erase(DataSubject::fromString('ana')));
        self::assertEquals($report, $this->privacy->erase(DataSubject::fromString('ana@example.org')));
    }

    public function testTheDefaultTablesAreReported(): void
    {
        self::assertArrayHasKey('phil_easy_read_version.author', new EasyReadPrivacy($this->easyRead)->erase(DataSubject::fromString('ana'))->effects);
    }

    /**
     * @param array<array-key, mixed> $reviews
     *
     * @return list<array{mixed, mixed}>
     */
    private function reviewersAndComments(array $reviews): array
    {
        $read = [];

        foreach ($reviews as $review) {
            self::assertIsArray($review);
            $read[] = [$review['reviewer'], $review['comment']];
        }

        return $read;
    }
}
