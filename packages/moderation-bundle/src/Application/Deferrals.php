<?php

declare(strict_types=1);

namespace Phil\ModerationBundle\Application;

use DateTimeImmutable;
use Phil\ModerationBundle\Application\Contract\CurrentModerator;
use Phil\ModerationBundle\Application\Event\ReportsDeferred;
use Phil\ModerationBundle\Application\Exception\ModerationRefused;
use Phil\ModerationBundle\Domain\Contract\DeferralRepository;
use Phil\ModerationBundle\Domain\Contract\ReportRepository;
use Phil\ModerationBundle\Domain\Exception\InvalidModeration;
use Phil\ModerationBundle\Domain\ValueObject\Deferral;
use Phil\ModerationBundle\Domain\ValueObject\TargetReference;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * A moderator sets the open reports of a target aside until a date, with the motive — waiting for a court, for the
 * author's answer, for an event to pass —: the target leaves the queue, its reports stay open, and it comes back on
 * its own on that date. A decision on the target, or a hiding for review, ends the deferral at once.
 */
final readonly class Deferrals
{
    public function __construct(
        private DeferralRepository $deferrals,
        private ReportRepository $reports,
        private CurrentModerator $currentModerator,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * @throws ModerationRefused when nobody is a moderator, their role does not cover the type, or no report is open
     * @throws InvalidModeration when the motive is missing, or the date is not ahead within `Deferral::MAX_DAYS`
     */
    public function defer(TargetReference $target, ?string $reason, DateTimeImmutable $resumeAt): Deferral
    {
        $moderator = $this->moderatorFor($target->type);

        if ([] === $this->reports->openOn($target)) {
            throw ModerationRefused::because('Only a target with open reports is deferred.');
        }

        $deferral = new Deferral($target, $reason, $resumeAt, $moderator->member, $moderator->role->name, $this->clock->now());
        $this->deferrals->defer($deferral);
        $this->events?->dispatch(new ReportsDeferred($deferral));

        return $deferral;
    }

    /**
     * Brings the target back to the queue before its date.
     *
     * @throws ModerationRefused when nobody is a moderator or their role does not cover the type
     */
    public function resume(TargetReference $target): bool
    {
        $this->moderatorFor($target->type);

        return $this->deferrals->lift($target) > 0;
    }

    /**
     * The deferral of the target still pending, for the moderation.
     *
     * @phpstan-impure
     */
    public function on(TargetReference $target): ?Deferral
    {
        $deferral = $this->deferrals->on($target);

        return true === $deferral?->isPendingAt($this->clock->now()) ? $deferral : null;
    }

    /**
     * The pending deferrals of the types the current moderator's role covers, the soonest to resume first.
     *
     * @param positive-int $limit
     *
     * @return list<Deferral>
     *
     * @phpstan-impure
     */
    public function pending(int $limit): array
    {
        $moderator = $this->currentModerator->moderator();

        return $moderator instanceof Moderator ? $this->deferrals->pending($this->clock->now(), $limit, Roles::typesOf([$moderator->role])) : [];
    }

    private function moderatorFor(string $type): Moderator
    {
        $moderator = $this->currentModerator->moderator() ?? throw ModerationRefused::because('Only a moderator defers reports.');

        if (!$moderator->role->covers($type)) {
            throw ModerationRefused::because(\sprintf('The role "%s" does not decide on "%s".', $moderator->role->name, $type));
        }

        return $moderator;
    }
}
