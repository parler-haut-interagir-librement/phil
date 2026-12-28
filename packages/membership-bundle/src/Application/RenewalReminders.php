<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Application;

use DateTimeImmutable;
use Phil\MembershipBundle\Domain\Contract\MembershipRepository;
use Phil\MembershipBundle\Domain\Event\MembershipExpiring;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Tells the holders of memberships that end soon to renew them, once per end: a membership renewed and ending again
 * is told again. Memberships paid by a subscription are left out, since the subscription renews itself.
 *
 * It dispatches `MembershipExpiring`; the application's listener sends the message, through phil/notifications-bundle
 * or its own mailer. Whoever calls it flushes, or the same members are told again: the command does.
 */
final readonly class RenewalReminders
{
    public function __construct(
        private MembershipRepository $memberships,
        private EventDispatcherInterface $dispatcher,
        private int $daysBefore,
        private int $batch,
    ) {
    }

    /**
     * @return int how many reminders were dispatched
     */
    public function send(DateTimeImmutable $at): int
    {
        $sent = 0;

        foreach ($this->memberships->awaitingReminder($at, $at->modify(\sprintf('+%d days', $this->daysBefore)), $this->batch) as $membership) {
            // Marked once told: a listener that fails leaves the member to be told by the next run.
            $this->dispatcher->dispatch(new MembershipExpiring($membership->id, $membership->member, $membership->level(), $membership->endsAt(), $at));
            $membership->markReminded();
            ++$sent;
        }

        return $sent;
    }
}
