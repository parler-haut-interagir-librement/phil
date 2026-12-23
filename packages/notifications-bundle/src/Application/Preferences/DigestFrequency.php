<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Application\Preferences;

use DateTimeImmutable;

/**
 * How often a recipient gets the email digest of their unread notifications.
 */
enum DigestFrequency: string
{
    /** No digest: email is sent as each notification comes. */
    case Never = 'never';

    case Daily = 'daily';

    case Weekly = 'weekly';

    /**
     * How far back a digest looks, as a date modifier; none without a digest.
     */
    public function window(): ?string
    {
        return match ($this) {
            self::Never => null,
            self::Daily => '-1 day',
            self::Weekly => '-7 days',
        };
    }

    /** How far back a digest looks from a moment; null without a digest. */
    public function since(DateTimeImmutable $at): ?DateTimeImmutable
    {
        $window = $this->window();

        return null === $window ? null : $at->modify($window);
    }
}
