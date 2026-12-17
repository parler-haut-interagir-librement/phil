<?php

declare(strict_types=1);

namespace Phil\ProposalReview\Tests\Unit;

use DateTimeImmutable;
use Phil\ProposalReview\Event\ProposalRevised;
use Phil\ProposalReview\Exception\InvalidInput;
use Phil\ProposalReview\Exception\NotFound;
use Phil\ProposalReview\Exception\Refused;
use Phil\ProposalReview\Proposal;
use Phil\ProposalReview\Review;
use Phil\ProposalReview\ReviewBoard;
use Phil\ProposalReview\ReviewPolicy;
use Phil\ProposalReview\Score;
use Phil\ProposalReview\Standing;
use Phil\ProposalReview\Tests\Unit\Fixture\Jury;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A proposal corrected by its author goes back into the review queue; an annotation by the committee does not.
 */
#[CoversClass(ReviewBoard::class)]
#[CoversClass(Proposal::class)]
#[CoversClass(Review::class)]
#[CoversClass(ProposalRevised::class)]
final class RevisionTest extends TestCase
{
    public function testAnAuthorsCorrectionGoesBackToTheReviewQueueWithItsHistoryKept(): void
    {
        $jury = $this->jury(new ReviewPolicy(minReviews: 1, assignedOnly: false))->at('2026-11-12 00:00:00 UTC');
        $first = $jury->board->review('cfp', 'talk-1', 'r-1', $this->scores(2, 2));
        $jury->board->review('cfp', 'talk-1', 'r-2', $this->scores(1, 0));
        self::assertSame(1, $first->revision);
        self::assertSame('talk-2', $jury->board->nextFor('r-1', 'cfp'));
        $jury->events->dispatched = [];

        $revised = $jury->board->revise('cfp', 'talk-1', 'u-1');

        self::assertSame(2, $revised->revision);
        self::assertEquals($revised, $jury->board->proposal('cfp', 'talk-1'));
        self::assertEquals([new ProposalRevised('cfp', 'talk-1', 2)], $jury->events->dispatched);
        self::assertSame('talk-1', $jury->board->nextFor('r-1', 'cfp'));
        self::assertSame('talk-1', $jury->board->nextFor('r-2', 'cfp'));
        self::assertSame([1, 1], array_map(static fn (Review $review): int => $review->revision, $jury->board->reviewsVisibleTo('r-1', 'cfp', 'talk-1')));
        self::assertEquals(new Standing('talk-1', 0, null, false, null), $this->standingOf($jury, 'talk-1'));

        $again = $jury->board->review('cfp', 'talk-1', 'r-1', $this->scores(5, 10));

        self::assertSame(2, $again->revision);
        self::assertEquals(new Standing('talk-1', 1, 1.0, true, null), $this->standingOf($jury, 'talk-1'));
        self::assertSame('talk-2', $jury->board->nextFor('r-1', 'cfp'));
        $jury->board->review('cfp', 'talk-2', 'r-3', $this->scores(1, 1));
        self::assertSame('talk-1', $jury->board->nextFor('r-2', 'cfp'));
        self::assertSame([2, 1], array_map(static fn (Review $review): int => $review->revision, $jury->reviews->ofProposal('cfp', 'talk-1')));
    }

    public function testACommitteeAnnotationLeavesTheProposalInItsQueue(): void
    {
        $jury = $this->jury(new ReviewPolicy(minReviews: 1, assignedOnly: false))->at('2026-11-12 00:00:00 UTC');
        $jury->board->review('cfp', 'talk-1', 'r-1', $this->scores(5, 10));
        $jury->events->dispatched = [];

        foreach (['r-1', 'chair', 'u-2'] as $member) {
            $this->assertRefused(static fn (): Proposal => $jury->board->revise('cfp', 'talk-1', $member), 'Only an author revises a proposal.');
        }

        self::assertSame(1, $jury->board->proposal('cfp', 'talk-1')->revision);
        self::assertSame([], $jury->events->dispatched);
        self::assertSame('talk-2', $jury->board->nextFor('r-1', 'cfp'));
        self::assertEquals(new Standing('talk-1', 1, 1.0, true, null), $this->standingOf($jury, 'talk-1'));
    }

    public function testAProposalIsRevisedDuringSubmissionOrReviewOnly(): void
    {
        $jury = $this->jury();
        self::assertSame(2, $jury->board->revise('cfp', 'talk-1', 'u-1')->revision);
        self::assertSame(2, $jury->board->submit('cfp', 'talk-1', ['u-1', 'u-9'])->revision);
        self::assertSame(1, $jury->board->submit('cfp', 'talk-5', ['u-5'])->revision);

        $jury->at('2026-11-19 23:59:59 UTC');
        self::assertSame(3, $jury->board->revise('cfp', 'talk-1', 'u-9')->revision);

        foreach (['2026-11-20 00:00:00 UTC', '2026-11-23 00:00:00 UTC', '2026-12-01 00:00:00 UTC'] as $moment) {
            $jury->at($moment);
            $this->assertRefused(static fn (): Proposal => $jury->board->revise('cfp', 'talk-1', 'chair'), 'Proposals are revised during submission or review, while they can be scored again.');
        }

        $early = $this->jury();
        $early->at('2026-10-31 23:59:59 UTC');
        $this->assertRefused(static fn (): Proposal => $early->board->revise('cfp', 'talk-1', 'u-1'), 'Proposals are revised during submission or review, while they can be scored again.');

        $this->expectException(NotFound::class);
        $this->expectExceptionMessageIs('Campaign "cfp" has no proposal "talk-9".');
        $jury->board->revise('cfp', 'talk-9', 'u-1');
    }

    public function testABoardWithoutDispatcherRevises(): void
    {
        $jury = $this->jury();
        $board = new ReviewBoard($jury->campaigns, $jury->proposals, $jury->reviews, $jury->clock);
        $jury->events->dispatched = [];

        self::assertSame(2, $board->revise('cfp', 'talk-1', 'u-1')->revision);
        self::assertSame([], $jury->events->dispatched);
    }

    public function testTheMostReviewsCountTheCurrentRevision(): void
    {
        $jury = $this->jury(new ReviewPolicy(minReviews: 1, maxReviews: 1, assignedOnly: false))->at('2026-11-12 00:00:00 UTC');
        $jury->board->review('cfp', 'talk-1', 'r-1', $this->scores(3, 3));
        self::assertFalse($jury->board->mayReview('r-2', 'cfp', 'talk-1'));

        $jury->board->revise('cfp', 'talk-1', 'u-1');
        self::assertTrue($jury->board->mayReview('r-1', 'cfp', 'talk-1'));
        self::assertTrue($jury->board->mayReview('r-2', 'cfp', 'talk-1'));

        $jury->board->review('cfp', 'talk-1', 'r-2', $this->scores(3, 3));
        self::assertFalse($jury->board->mayReview('r-1', 'cfp', 'talk-1'));
        self::assertTrue($jury->board->mayReview('r-2', 'cfp', 'talk-1'));
    }

    public function testARevisionIsBounded(): void
    {
        $proposal = new Proposal('cfp', 'talk-1', ['u-1', 'u-2'], Proposal::MAX_REVISION - 1);
        self::assertEquals(new Proposal('cfp', 'talk-1', ['u-1', 'u-2'], Proposal::MAX_REVISION), $proposal->revised());
        self::assertSame(1, new Proposal('cfp', 'p', [])->revision);
        self::assertSame(1, new Review('cfp', 'p', 'r', [], new DateTimeImmutable())->revision);
        self::assertSame(Proposal::MAX_REVISION, new Review('cfp', 'p', 'r', [], new DateTimeImmutable(), Proposal::MAX_REVISION)->revision);

        foreach ([
            static fn (): Proposal => new Proposal('cfp', 'p', [], 0),
            static fn (): Proposal => new Proposal('cfp', 'p', [], Proposal::MAX_REVISION + 1),
            static fn (): Proposal => new Proposal('cfp', 'p', [], Proposal::MAX_REVISION)->revised(),
            static fn (): Review => new Review('cfp', 'p', 'r', [], new DateTimeImmutable(), 0),
            static fn (): Review => new Review('cfp', 'p', 'r', [], new DateTimeImmutable(), Proposal::MAX_REVISION + 1),
        ] as $build) {
            try {
                $build();
                self::fail('A revision is bounded.');
            } catch (InvalidInput $invalidInput) {
                self::assertSame('A proposal revision is 1 to 1000.', $invalidInput->getMessage());
            }
        }
    }

    public function testAReviewIsOfOneRevisionOfOneProposal(): void
    {
        $review = new Review('cfp', 'talk-1', 'r-1', [], new DateTimeImmutable(), 2);

        self::assertTrue($review->isOf(new Proposal('cfp', 'talk-1', [], 2)));
        self::assertFalse($review->isOf(new Proposal('cfp', 'talk-1', [], 1)));
        self::assertFalse($review->isOf(new Proposal('cfp', 'talk-2', [], 2)));
        self::assertFalse($review->isOf(new Proposal('other', 'talk-1', [], 2)));
    }

    private function jury(ReviewPolicy $policy = new ReviewPolicy(minReviews: 2)): Jury
    {
        $jury = new Jury($policy);
        $jury->board->submit('cfp', 'talk-1', ['u-1', 'u-9']);
        $jury->board->submit('cfp', 'talk-2', ['u-2']);

        return $jury;
    }

    private function standingOf(Jury $jury, string $proposal): ?Standing
    {
        return array_find($jury->board->standings('cfp'), static fn (Standing $standing): bool => $standing->proposal === $proposal);
    }

    /**
     * @return list<Score>
     */
    private function scores(int $content, int $clarity): array
    {
        return [new Score('content', $content), new Score('clarity', $clarity)];
    }

    private function assertRefused(callable $call, string $message): void
    {
        try {
            $call();
            self::fail($message);
        } catch (Refused $refused) {
            self::assertSame($message, $refused->getMessage());
        }
    }
}
