<?php

declare(strict_types=1);

namespace Phil\EasyRead\Tests\Unit;

use DateTimeImmutable;
use Phil\EasyRead\Audience;
use Phil\EasyRead\ContentRef;
use Phil\EasyRead\Level;
use Phil\EasyRead\Review;
use Phil\EasyRead\ReviewerRole;
use Phil\EasyRead\Status;
use Phil\EasyRead\Version;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Version::class)]
final class VersionTest extends TestCase
{
    public function testAVersionGivesItsValues(): void
    {
        $version = $this->version(Level::EasyRead, Status::Validated, [$this->review('ed', ReviewerRole::Editor, true), $this->review('reader', ReviewerRole::Panel, true)]);

        self::assertSame([
            'id' => '01JEXAMPKE0000000000000000',
            'content' => 'page:42',
            'level' => 'easy-read',
            'locale' => 'fr',
            'audience' => ['description' => 'Parents', 'barriers' => ['Long sentences']],
            'text' => 'Vous recevez une lettre.',
            'source_fingerprint' => 'r1',
            'author' => 'ana',
            'disclosure' => 'disclosure:7',
            'status' => 'validated',
            'created_at' => '2026-12-05T10:00:00+00:00',
            'updated_at' => '2026-12-05T11:00:00+00:00',
            'justifications' => ['capitals' => 'The name of the board.'],
            'reviews' => [
                ['reviewer' => 'ed', 'role' => 'editor', 'approved' => true, 'comment' => null, 'at' => '2026-12-05T10:30:00+00:00'],
                ['reviewer' => 'reader', 'role' => 'panel', 'approved' => true, 'comment' => null, 'at' => '2026-12-05T10:30:00+00:00'],
            ],
            'withdrawn_by' => 'wd',
            'withdrawal_reason' => 'Gone.',
            'revised_by' => 'rv',
        ], $version->toArray());
    }

    public function testOnlyAnEasyReadVersionValidatedByItsReadersCarriesTheLogo(): void
    {
        $panel = [$this->review('ed', ReviewerRole::Editor, true), $this->review('reader', ReviewerRole::Panel, true)];

        self::assertTrue($this->version(Level::EasyRead, Status::Validated, $panel)->mayCarryEasyReadLogo());
        self::assertFalse($this->version(Level::PlainLanguage, Status::Validated, $panel)->mayCarryEasyReadLogo());
        self::assertFalse($this->version(Level::EasyRead, Status::InReview, $panel)->mayCarryEasyReadLogo());
        self::assertFalse($this->version(Level::EasyRead, Status::Superseded, $panel)->mayCarryEasyReadLogo());
        self::assertFalse($this->version(Level::EasyRead, Status::Validated, [$this->review('ed', ReviewerRole::Editor, true)])->mayCarryEasyReadLogo());
        self::assertFalse($this->version(Level::EasyRead, Status::Validated, [$this->review('reader', ReviewerRole::Panel, false)])->mayCarryEasyReadLogo());
    }

    public function testApprovalsAreCountedByRole(): void
    {
        $version = $this->version(Level::EasyRead, Status::InReview, [
            $this->review('ed', ReviewerRole::Editor, true),
            $this->review('r1', ReviewerRole::Panel, true),
            $this->review('r2', ReviewerRole::Panel, false),
            $this->review('r3', ReviewerRole::Panel, true),
        ]);

        self::assertSame(1, $version->approvals(ReviewerRole::Editor));
        self::assertSame(2, $version->approvals(ReviewerRole::Panel));
    }

    public function testWithChangesOnlyWhatItIsGiven(): void
    {
        $version = $this->version(Level::EasyRead, Status::Draft, [$this->review('ed', ReviewerRole::Editor, true)]);
        $at = new DateTimeImmutable('2026-12-06T09:00:00+00:00');
        $same = $version->with(Status::InReview, $at);

        self::assertSame(Status::InReview, $same->status);
        self::assertSame($at, $same->updatedAt);
        self::assertSame(array_merge($version->toArray(), ['status' => 'in-review', 'updated_at' => '2026-12-06T09:00:00+00:00']), $same->toArray());

        $changed = $version->with(Status::Withdrawn, $at, 'Autre texte.', null, ['long-words' => 'Kept.'], [], 'wd2', 'Other.', 'rv2');

        self::assertSame('Autre texte.', $changed->text);
        self::assertNull($changed->disclosure);
        self::assertSame(['long-words' => 'Kept.'], $changed->justifications);
        self::assertSame([], $changed->reviews);
        self::assertSame('wd2', $changed->withdrawnBy);
        self::assertSame('Other.', $changed->withdrawalReason);
        self::assertSame('rv2', $changed->revisedBy);
        self::assertSame('disclosure:8', $version->with(Status::Draft, $at, 'Autre texte.', 'disclosure:8')->disclosure);
        self::assertSame('disclosure:7', $version->with(Status::Draft, $at, null, 'disclosure:8')->disclosure);
    }

    public function testAForgottenMemberLeavesTheVersion(): void
    {
        $version = $this->version(Level::EasyRead, Status::Validated, [$this->review('ana', ReviewerRole::Editor, true), $this->review('reader', ReviewerRole::Panel, true)], 'ana', 'ana', 'ana');
        $forgotten = $version->withoutMember('ana')->toArray();

        self::assertNull($forgotten['author']);
        self::assertNull($forgotten['withdrawn_by']);
        self::assertNull($forgotten['revised_by']);
        self::assertNull($forgotten['reviews'][0]['reviewer']);
        self::assertSame('reader', $forgotten['reviews'][1]['reviewer']);
        self::assertSame(array_merge($version->toArray(), ['author' => null, 'withdrawn_by' => null, 'revised_by' => null, 'reviews' => $forgotten['reviews']]), $forgotten);
        self::assertSame($version->toArray(), $version->withoutMember('nobody')->toArray());
    }

    public function testAVersionInvolvesWhoWroteRevisedReviewedOrWithdrewIt(): void
    {
        $version = $this->version(Level::EasyRead, Status::Withdrawn, [$this->review('ed', ReviewerRole::Editor, true)]);

        self::assertTrue($version->involves('ana'));
        self::assertTrue($version->involves('rv'));
        self::assertTrue($version->involves('ed'));
        self::assertTrue($version->involves('wd'));
        self::assertFalse($version->involves('nobody'));
        self::assertTrue($version->isWrittenBy('ana'));
        self::assertTrue($version->isWrittenBy('rv'));
        self::assertFalse($version->isWrittenBy('ed'));
        self::assertFalse($version->isWrittenBy('wd'));
    }

    /**
     * @param list<Review> $reviews
     */
    private function version(Level $level, Status $status, array $reviews, string $author = 'ana', string $withdrawnBy = 'wd', string $revisedBy = 'rv'): Version
    {
        return new Version(
            '01JEXAMPKE0000000000000000',
            new ContentRef('page', '42'),
            $level,
            'fr',
            new Audience('Parents', ['Long sentences']),
            'Vous recevez une lettre.',
            'r1',
            $author,
            'disclosure:7',
            $status,
            new DateTimeImmutable('2026-12-05T10:00:00+00:00'),
            new DateTimeImmutable('2026-12-05T11:00:00+00:00'),
            ['capitals' => 'The name of the board.'],
            $reviews,
            $withdrawnBy,
            'Gone.',
            $revisedBy,
        );
    }

    private function review(string $reviewer, ReviewerRole $role, bool $approved): Review
    {
        return new Review($reviewer, $role, $approved, null, new DateTimeImmutable('2026-12-05T10:30:00+00:00'));
    }
}
