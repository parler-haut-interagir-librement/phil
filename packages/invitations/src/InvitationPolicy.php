<?php

declare(strict_types=1);

namespace Phil\Invitations;

use DateInterval;
use DateMalformedIntervalStringException;
use DateTimeImmutable;
use Phil\Invitations\Exception\InvalidInvitation;

/**
 * The limits every invitation lives under, secure by default: valid seven days, at most ninety; twenty invitations
 * pending per inviter; fifty sent per inviter and per day; three sends again; fifty uses for a shared link.
 */
final readonly class InvitationPolicy
{
    public const string MAX_VALIDITY = 'P90D';

    /**
     * The bound of every count of the policy, also the most uses of a shared invitation.
     */
    public const int MAX_LIMIT = Invitation::MAX_USES;

    public DateInterval $validity;

    public DateInterval $window;

    public function __construct(
        string $validity = 'P7D',
        public int $maxPending = 20,
        public int $maxPerWindow = 50,
        public string $windowDuration = 'P1D',
        public int $maxResends = 3,
        public int $defaultSharedUses = 50,
    ) {
        $this->validity = self::duration($validity, 'validity');
        $this->window = self::duration($windowDuration, 'window');

        $origin = new DateTimeImmutable('@0');

        if ($origin->add($this->validity) > $origin->add(new DateInterval(self::MAX_VALIDITY))) {
            throw InvalidInvitation::because('An invitation is valid ninety days at the most.');
        }

        foreach (['maxPending' => $maxPending, 'maxPerWindow' => $maxPerWindow, 'defaultSharedUses' => $defaultSharedUses] as $name => $limit) {
            if ($limit < 1 || $limit > self::MAX_LIMIT) {
                throw InvalidInvitation::because(\sprintf('The limit "%s" is 1 to %d.', $name, self::MAX_LIMIT));
            }
        }

        if ($maxResends < 0 || $maxResends > 16) {
            throw InvalidInvitation::because('An invitation is sent again 0 to 16 times.');
        }
    }

    /**
     * The moment an invitation sent now expires: the validity given, or the policy's.
     */
    public function expiry(DateTimeImmutable $now, ?string $validity = null): DateTimeImmutable
    {
        $interval = null === $validity ? $this->validity : self::duration($validity, 'validity');
        $expiresAt = $now->add($interval);

        if ($expiresAt > $now->add(new DateInterval(self::MAX_VALIDITY))) {
            throw InvalidInvitation::because('An invitation is valid ninety days at the most.');
        }

        return $expiresAt;
    }

    /**
     * An ISO 8601 duration longer than zero, such as `P7D` or `PT12H`.
     */
    public static function duration(string $text, string $name): DateInterval
    {
        try {
            $interval = new DateInterval($text);
        } catch (DateMalformedIntervalStringException) {
            throw InvalidInvitation::because(\sprintf('The %s "%s" is not an ISO 8601 duration such as P7D.', $name, $text));
        }

        $origin = new DateTimeImmutable('@0');

        if ($origin->add($interval) <= $origin) {
            throw InvalidInvitation::because(\sprintf('The %s "%s" is longer than zero.', $name, $text));
        }

        return $interval;
    }
}
