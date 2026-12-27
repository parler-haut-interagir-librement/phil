<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Watch;

use DateTimeImmutable;
use Phil\DigitalSignage\Exception\InvalidSignage;
use Phil\DigitalSignage\Screen\Screen;
use Phil\DigitalSignage\Screen\ScreenComposer;
use Psr\Clock\ClockInterface;

/**
 * Notices a screen that stopped asking for its page — frozen, turned off or cut from the network — and tells the
 * team once for each silence.
 *
 * A working screen asks at least every five minutes. The watch keeps nothing itself: several workers may run it.
 */
final readonly class ScreenWatch
{
    /** Three refreshes: one lost request says nothing of a screen. */
    public const int DEFAULT_SILENT_AFTER_SECONDS = 3 * ScreenComposer::MAX_REFRESH_SECONDS;

    public const int MAX_SILENT_AFTER_SECONDS = 86_400;

    /**
     * @param int $silentAfterSeconds how long a screen may go without asking, longer than the five minutes between two
     *                                requests of a working one, a day at most
     *
     * @throws InvalidSignage
     */
    public function __construct(
        private ClockInterface $clock,
        private ScreenContacts $contacts,
        private ScreenAlerts $alerts,
        private int $silentAfterSeconds = self::DEFAULT_SILENT_AFTER_SECONDS,
    ) {
        if ($silentAfterSeconds <= ScreenComposer::MAX_REFRESH_SECONDS || $silentAfterSeconds > self::MAX_SILENT_AFTER_SECONDS) {
            throw InvalidSignage::because(\sprintf('A screen is silent after more than %d seconds and %d at most.', ScreenComposer::MAX_REFRESH_SECONDS, self::MAX_SILENT_AFTER_SECONDS));
        }
    }

    /**
     * Keeps that a screen asked for its page now. Called for the requests of the screens only: someone who opens the
     * page elsewhere would hide a silent screen.
     */
    public function heard(Screen $screen): void
    {
        $this->contacts->record($screen->id, $this->clock->now());
    }

    /**
     * Where each screen stands, for a page of the team.
     *
     * @param iterable<Screen> $screens
     *
     * @return list<ScreenContact>
     */
    public function contacts(iterable $screens): array
    {
        $now = $this->clock->now()->getTimestamp();
        $contacts = [];

        foreach ($screens as $screen) {
            $last = $this->contacts->last($screen->id);
            $state = match (true) {
                !$last instanceof DateTimeImmutable => ContactState::Never,
                $now - $last->getTimestamp() > $this->silentAfterSeconds => ContactState::Silent,
                default => ContactState::Responding,
            };

            $contacts[] = new ScreenContact($screen, $state, $last);
        }

        return $contacts;
    }

    /**
     * Tells the team of each screen gone silent that it was not told of. A screen that never asked is not told: it has
     * not stopped.
     *
     * @param iterable<Screen> $screens those expected to be on now
     *
     * @return list<string> the identifiers of the screens told
     */
    public function alert(iterable $screens): array
    {
        $told = [];

        foreach ($this->contacts($screens) as $contact) {
            $since = $contact->lastAt;

            if (ContactState::Silent !== $contact->state || !$since instanceof DateTimeImmutable || !$this->contacts->claimAlert($contact->screen->id, $since)) {
                continue;
            }

            $this->alerts->silent($contact->screen, $since);
            $told[] = $contact->screen->id;
        }

        return $told;
    }
}
