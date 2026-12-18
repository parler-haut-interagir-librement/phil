<?php

declare(strict_types=1);

namespace Phil\ModerationBundle\Application;

use Phil\ModerationBundle\Application\Contract\CurrentMember;
use Phil\ModerationBundle\Application\Event\ContentHeldForReview;
use Phil\ModerationBundle\Domain\Contract\DeferralRepository;
use Phil\ModerationBundle\Domain\Contract\ReportRepository;
use Phil\ModerationBundle\Domain\Status\DecisionAction;
use Phil\ModerationBundle\Domain\Status\ReportSource;
use Phil\ModerationBundle\Domain\ValueObject\MemberId;
use Phil\ModerationBundle\Domain\ValueObject\Report;
use Phil\ModerationBundle\Domain\ValueObject\TargetReference;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Hides a content for review once the configured number of members reported it: a report of the bundle joins the
 * queue, with the reason most of them gave, and the content is hidden until a moderator restores or confirms it. Its
 * author reads that reason; a deferral of the target ends, so that the queue shows it again.
 *
 * Off without a threshold. Every decision closes the reports, so the count starts again after one.
 */
final readonly class ReviewHolds
{
    /**
     * @param positive-int|null $threshold the open reports from distinct members that hide a content; never when null
     */
    public function __construct(
        private ReportRepository $reports,
        private ModerationTargets $targets,
        private CurrentMember $currentMember,
        private ClockInterface $clock,
        private ?int $threshold = null,
        private ?DeferralRepository $deferrals = null,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * Hides the target when the open reports of members reach the threshold, unless it is already hidden for review.
     *
     * @return Report|null the report of the bundle that hid it, when it did
     *
     * @throws Exception\UnknownTarget when no package registered the type
     */
    public function consider(TargetReference $target): ?Report
    {
        if (null === $this->threshold) {
            return null;
        }

        $open = $this->reports->openOn($target);

        if (array_any($open, static fn (Report $report): bool => \in_array($report->source, [ReportSource::ReviewThreshold, ReportSource::TrustedHide], true))) {
            return null;
        }

        $members = array_filter($open, static fn (Report $report): bool => ReportSource::Member === $report->source);

        if (\count($members) < $this->threshold) {
            return null;
        }

        $adapter = $this->targets->get($target->type);
        // Queued before hidden, as a trusted member's hiding: a failed hide leaves an open report on a visible content.
        $hold = Report::file($target, ReportSource::ReviewThreshold, $this->mostGiven($members), null, null, $this->clock->now());
        $this->reports->add($hold);
        $adapter->apply($target->id, DecisionAction::Hide);
        $this->deferrals?->lift($target);
        $this->events?->dispatch(new ContentHeldForReview($hold));

        return $hold;
    }

    /**
     * Why the content is hidden for review, for its author only.
     *
     * @phpstan-impure
     */
    public function forAuthor(TargetReference $target): ?ReviewHold
    {
        $member = $this->currentMember->member();

        if (!$member instanceof MemberId || !$this->targets->has($target->type)) {
            return null;
        }

        $author = $this->targets->get($target->type)->describe($target->id)?->author;

        if (!$author instanceof MemberId || !$author->equals($member)) {
            return null;
        }

        foreach ($this->reports->openOn($target) as $report) {
            if (ReportSource::ReviewThreshold === $report->source) {
                return new ReviewHold($report->reason, $report->reportedAt);
            }
        }

        return null;
    }

    public function threshold(): ?int
    {
        return $this->threshold;
    }

    /**
     * The reason most reports gave; between equals, the one given first.
     *
     * @param non-empty-array<Report> $reports
     */
    private function mostGiven(array $reports): string
    {
        $counts = array_count_values(array_map(static fn (Report $report): string => $report->reason, $reports));

        return (string) array_search(max($counts), $counts, true);
    }
}
