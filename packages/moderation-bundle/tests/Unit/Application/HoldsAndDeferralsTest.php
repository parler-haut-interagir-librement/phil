<?php

declare(strict_types=1);

namespace Phil\ModerationBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\ModerationBundle\Application\Decisions;
use Phil\ModerationBundle\Application\Deferrals;
use Phil\ModerationBundle\Application\Event\ContentHeldForReview;
use Phil\ModerationBundle\Application\Event\ReportsDeferred;
use Phil\ModerationBundle\Application\Exception\ModerationRefused;
use Phil\ModerationBundle\Application\Exception\UnknownTarget;
use Phil\ModerationBundle\Application\ModerationQueue;
use Phil\ModerationBundle\Application\ModerationTargets;
use Phil\ModerationBundle\Application\Reasons;
use Phil\ModerationBundle\Application\Reports;
use Phil\ModerationBundle\Application\ReviewHold;
use Phil\ModerationBundle\Application\ReviewHolds;
use Phil\ModerationBundle\Application\TargetView;
use Phil\ModerationBundle\Domain\Exception\InvalidModeration;
use Phil\ModerationBundle\Domain\Status\DecisionAction;
use Phil\ModerationBundle\Domain\Status\ReportSource;
use Phil\ModerationBundle\Domain\ValueObject\Deferral;
use Phil\ModerationBundle\Domain\ValueObject\MemberId;
use Phil\ModerationBundle\Domain\ValueObject\QueueItem;
use Phil\ModerationBundle\Domain\ValueObject\Report;
use Phil\ModerationBundle\Domain\ValueObject\TargetReference;
use Phil\ModerationBundle\Tests\Fixture\Refusals;
use Phil\ModerationBundle\Tests\Fixture\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ReviewHolds::class)]
#[CoversClass(Reports::class)]
#[CoversClass(Decisions::class)]
#[CoversClass(ModerationQueue::class)]
#[CoversClass(ReviewHold::class)]
#[CoversClass(Deferrals::class)]
#[CoversClass(ContentHeldForReview::class)]
#[CoversClass(ReportsDeferred::class)]
final class HoldsAndDeferralsTest extends TestCase
{
    use Refusals;

    public function testTheThresholdOfMembersHidesTheContentForReview(): void
    {
        $stage = $this->stage(3);
        $target = TargetReference::of('forum.post', '1');
        $stage->reportRepository->add(Report::file($target, ReportSource::WatchedWords, 'spam', null, null, $stage->clock->now()));
        $stage->people->signIn('m-1');
        $stage->reports->report($target, 'hate');
        $stage->people->signIn('m-2');
        $stage->reports->report($target, 'spam');
        $stage->reports->report($target, 'spam');

        self::assertSame([], $stage->posts->applied, 'a member counts once, the watched words never');

        $stage->clock->sleep(60);
        $stage->people->signIn('m-3');
        $stage->reports->report($target, 'hate');

        self::assertSame([['1', DecisionAction::Hide]], $stage->posts->applied);
        $hold = $stage->events->of(ContentHeldForReview::class)[0]->report;
        self::assertSame(ReportSource::ReviewThreshold, $hold->source);
        self::assertSame('hate', $hold->reason, 'between equals, the reason given first');
        self::assertNull($hold->reporter);
        self::assertSame('2026-11-13 10:01:00', $hold->reportedAt->format('Y-m-d H:i:s'));

        $stage->people->signIn('m-4');
        $stage->reports->report($target, 'spam');
        self::assertCount(1, $this->applied($stage), 'a content hidden for review is not hidden again');
        self::assertCount(1, $stage->events->of(ContentHeldForReview::class));

        $stage->people->signIn('author');
        $seen = $stage->holds->forAuthor($target);
        self::assertInstanceOf(ReviewHold::class, $seen);
        self::assertSame('hate', $seen->reason);
        self::assertEquals($hold->reportedAt, $seen->since);
        $stage->people->signIn('m-1');
        self::assertNull($stage->holds->forAuthor($target), 'only the author reads why');
        $stage->people->signOut();
        self::assertNull($stage->holds->forAuthor($target));

        $stage->people->signIn('mod-1', $stage->moderator);
        $stage->decisions->decide($target, DecisionAction::Restore);
        $stage->people->signIn('author');
        self::assertNull($stage->holds->forAuthor($target), 'a decision ends the hold');
        self::assertSame(3, $stage->holds->threshold());
    }

    public function testTheServicesWorkWithoutTheirOptionalCollaborators(): void
    {
        $stage = $this->stage(null);
        $target = TargetReference::of('forum.post', '1');
        $targets = new ModerationTargets([$stage->posts]);
        $holds = new ReviewHolds($stage->reportRepository, $targets, $stage->people, $stage->clock, 2);
        $quiet = new Reports($stage->reportRepository, $targets, new Reasons(), $stage->people, $stage->clock, null, $holds);
        $bare = new Reports($stage->reportRepository, $targets, new Reasons(), $stage->people, $stage->clock);

        $stage->people->signIn('m-1');
        $bare->report($target, 'spam');
        $stage->people->signIn('m-2');
        self::assertSame(ReportSource::Member, $quiet->report($target, 'spam')->source);
        self::assertSame([['1', DecisionAction::Hide]], $stage->posts->applied, 'held without deferrals nor events');
        self::assertSame([], $stage->events->events);

        $stage->people->signIn('mod-1', $stage->moderator);
        $deferrals = new Deferrals($stage->deferralRepository, $stage->reportRepository, $stage->people, $stage->clock);
        $deferrals->defer($target, 'Later.', new DateTimeImmutable('2026-11-20 10:00:00 UTC'));
        self::assertNull($deferrals->on(TargetReference::of('comment', '7')), 'a target never deferred');
        $queue = new ModerationQueue($stage->reportRepository, $stage->decisionRepository, $targets, $stage->people);
        self::assertSame(1, $queue->count(), 'without a clock, the deferrals are not read');
        self::assertCount(1, $queue->items(10));
        $decisions = new Decisions($stage->decisionRepository, $stage->reportRepository, $stage->sandboxRepository, $targets, $stage->people, $stage->clock);
        $decisions->decide($target, DecisionAction::Restore);
        self::assertNotNull($stage->deferralRepository->on($target), 'without its store, a decision leaves the deferral');
        self::assertSame([], $stage->events->events);
    }

    public function testTheMostGivenReasonWins(): void
    {
        $stage = $this->stage(3);
        $target = TargetReference::of('forum.post', '1');

        foreach (['m-1' => 'hate', 'm-2' => 'spam', 'm-3' => 'spam'] as $member => $reason) {
            $stage->people->signIn($member);
            $stage->reports->report($target, $reason);
        }

        self::assertSame('spam', $stage->events->of(ContentHeldForReview::class)[0]->report->reason);
    }

    public function testNoHoldWithoutAThresholdOrOnATrustedHiding(): void
    {
        $stage = $this->stage(null);
        $target = TargetReference::of('forum.post', '1');

        foreach (['m-1', 'm-2', 'm-3', 'm-4'] as $member) {
            $stage->people->signIn($member);
            $stage->reports->report($target, 'spam');
        }

        self::assertSame([], $stage->posts->applied);
        self::assertNull($stage->holds->threshold());
        self::assertNull($stage->holds->consider($target));

        $trusted = $this->stage(2);
        $trusted->people->trusted = ['t-1'];
        $trusted->people->signIn('t-1');
        $trusted->hides->hide($target);
        $trusted->people->signIn('m-1');
        $trusted->reports->report($target, 'spam');
        $trusted->people->signIn('m-2');
        $trusted->reports->report($target, 'spam');

        self::assertSame([['1', DecisionAction::Hide]], $trusted->posts->applied, 'a content a trusted member hid is not hidden again');
    }

    public function testTheHoldOfAnUnknownOrUnreadableTarget(): void
    {
        $stage = $this->stage(2);
        $stage->people->signIn('author');

        self::assertNull($stage->holds->forAuthor(TargetReference::of('listing', '1')));
        self::assertNull($stage->holds->forAuthor(TargetReference::of('forum.post', 'gone')));
        self::assertNull($stage->holds->consider(TargetReference::of('listing', '1')), 'no report, no hold');
        $stage->reportRepository->add(Report::file(TargetReference::of('listing', '1'), ReportSource::Member, 'spam', MemberId::of('m-1'), null, $stage->clock->now()));
        $stage->reportRepository->add(Report::file(TargetReference::of('listing', '1'), ReportSource::Member, 'spam', MemberId::of('m-2'), null, $stage->clock->now()));
        self::assertRefused(UnknownTarget::class, 'listing', static fn (): ?Report => $stage->holds->consider(TargetReference::of('listing', '1')));
        self::assertCount(2, $stage->reportRepository->openOn(TargetReference::of('listing', '1')), 'nothing is filed for a type no package registered');
    }

    public function testAFailedHidingLeavesTheHoldInTheQueue(): void
    {
        $stage = $this->stage(2);
        $target = TargetReference::of('forum.post', '1');
        $stage->people->signIn('m-1');
        $stage->reports->report($target, 'spam');
        $stage->posts->failure = new RuntimeException('storage down');
        $stage->people->signIn('m-2');

        self::assertRefused(RuntimeException::class, 'storage down', static fn (): Report => $stage->reports->report($target, 'spam'));
        self::assertSame([ReportSource::Member, ReportSource::Member, ReportSource::ReviewThreshold], array_map(static fn (Report $report): ReportSource => $report->source, $stage->reportRepository->openOn($target)));
    }

    public function testAModeratorDefersTheReportsUntilADate(): void
    {
        $stage = $this->stage(null);
        $target = TargetReference::of('forum.post', '1');
        $other = TargetReference::of('comment', '7');
        $stage->people->signIn('m-1');
        $stage->reports->report($target, 'spam');
        $stage->reports->report($other, 'spam');
        $stage->people->signIn('mod-1', $stage->moderator);

        $deferral = $stage->deferrals->defer($target, '  Waiting for the court.  ', new DateTimeImmutable('2026-11-20 10:00:00 UTC'));

        self::assertSame('Waiting for the court.', $deferral->reason);
        self::assertSame('mod-1', $deferral->deferredBy?->value);
        self::assertSame('moderator', $deferral->role);
        self::assertSame($deferral, $stage->events->of(ReportsDeferred::class)[0]->deferral);
        self::assertSame(['comment'], array_map(static fn (QueueItem $item): string => $item->target->type, $stage->queue->items(10)));
        self::assertSame(1, $stage->queue->count());
        self::assertCount(1, $stage->reportRepository->openOn($target), 'the reports stay open');
        self::assertEquals($deferral, $stage->deferrals->on($target));
        self::assertEquals([$deferral], $stage->deferrals->pending(10));

        $stage->people->signIn('keeper', $stage->commentsOnly);
        self::assertSame([], $stage->deferrals->pending(10), 'a role sees the deferrals of its types');
        self::assertRefused(ModerationRefused::class, 'does not decide on "forum.post"', static fn (): bool => $stage->deferrals->resume($target));
        $stage->people->signIn('m-1');
        self::assertSame([], $stage->deferrals->pending(10));
        self::assertRefused(ModerationRefused::class, 'Only a moderator defers reports.', static fn (): bool => $stage->deferrals->resume($target));

        $stage->clock->sleep(7 * 86400);
        $stage->people->signIn('mod-1', $stage->moderator);
        self::assertSame(['comment', 'forum.post'], array_map(static fn (QueueItem $item): string => $item->target->type, $stage->queue->items(10)), 'the date brings it back');
        self::assertNull($stage->deferrals->on($target));
        self::assertSame([], $stage->deferrals->pending(10));
    }

    public function testADecisionAHoldOrAModeratorEndsTheDeferral(): void
    {
        $stage = $this->stage(2);
        $target = TargetReference::of('forum.post', '1');
        $resume = new DateTimeImmutable('2026-11-20 10:00:00 UTC');
        $stage->people->signIn('m-1');
        $stage->reports->report($target, 'spam');
        $stage->people->signIn('mod-1', $stage->moderator);
        $stage->deferrals->defer($target, 'Later.', $resume);

        self::assertTrue($stage->deferrals->resume($target));
        self::assertFalse($stage->deferrals->resume($target));
        self::assertSame(1, $stage->queue->count());

        $stage->deferrals->defer($target, 'Later.', $resume);
        $stage->people->signIn('m-2');
        $stage->reports->report($target, 'spam');
        self::assertNull($stage->deferralRepository->on($target), 'a hold for review brings it back');

        $stage->people->signIn('mod-1', $stage->moderator);
        $stage->deferrals->defer($target, 'Later.', $resume);
        $stage->decisions->decide($target, DecisionAction::Dismiss);
        self::assertNull($stage->deferralRepository->on($target), 'a decision ends it');
    }

    public function testADeferralIsRefused(): void
    {
        $stage = $this->stage(null);
        $target = TargetReference::of('forum.post', '1');
        $resume = new DateTimeImmutable('2026-11-20 10:00:00 UTC');

        self::assertRefused(ModerationRefused::class, 'Only a moderator defers reports.', static fn (): Deferral => $stage->deferrals->defer($target, 'Later.', $resume));
        $stage->people->signIn('keeper', $stage->commentsOnly);
        self::assertRefused(ModerationRefused::class, 'The role "comment-keeper" does not decide on "forum.post".', static fn (): Deferral => $stage->deferrals->defer($target, 'Later.', $resume));
        $stage->people->signIn('mod-1', $stage->moderator);
        self::assertRefused(ModerationRefused::class, 'Only a target with open reports is deferred.', static fn (): Deferral => $stage->deferrals->defer($target, 'Later.', $resume));

        $stage->people->signIn('m-1');
        $stage->reports->report($target, 'spam');
        $stage->people->signIn('mod-1', $stage->moderator);
        self::assertRefused(InvalidModeration::class, 'A deferral says why the reports wait.', static fn (): Deferral => $stage->deferrals->defer($target, ' ', $resume));
        self::assertRefused(InvalidModeration::class, 'A deferral resumes after the moment it is made.', static fn (): Deferral => $stage->deferrals->defer($target, 'Later.', $stage->clock->now()));
        self::assertRefused(InvalidModeration::class, 'A deferral resumes within 90 days.', static fn (): Deferral => $stage->deferrals->defer($target, 'Later.', $stage->clock->now()->modify('+90 days +1 second')));
        self::assertNull($stage->deferralRepository->on($target));
        self::assertSame([], $stage->events->of(ReportsDeferred::class));
    }

    /**
     * The actions applied so far, read again after the calls that may have added to them.
     *
     * @return list<array{string, DecisionAction}>
     */
    private function applied(Stage $stage): array
    {
        return $stage->posts->applied;
    }

    /**
     * @param positive-int|null $threshold
     */
    private function stage(?int $threshold): Stage
    {
        $stage = new Stage(sandboxTypes: [], holdThreshold: $threshold);
        $stage->posts->contents['1'] = new TargetView('A post', author: MemberId::of('author'));

        return $stage;
    }
}
