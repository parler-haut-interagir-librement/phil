<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Application;

use DateInterval;
use DateTimeImmutable;
use Phil\EditorialCalendar\ICalendar\ICalendarWriter;
use Phil\EditorialCalendarBundle\Application\Contract\CalendarAccess;
use Phil\EditorialCalendarBundle\Domain\Contract\CalendarRepository;
use Phil\EditorialCalendarBundle\Domain\Contract\FeedTokenRepository;
use Phil\EditorialCalendarBundle\Domain\Exception\InputRefused;
use Phil\EditorialCalendarBundle\Domain\Model\FeedToken;
use Psr\Clock\ClockInterface;

/**
 * The calendar as an iCalendar stream, at a secret address each account asks for: 32 random bytes, of which only the
 * SHA-256 digest is kept. A new address revokes the one before, and the right to see the calendar is asked again at
 * each reading.
 */
final readonly class EditorialFeeds
{
    /** The pattern of a secret, checked before any digest is looked up. */
    public const string PATTERN = '[0-9a-f]{64}';

    private const int MAX_ENTRIES = 2000;

    /**
     * @param string|null $domain the host name of the identifiers of the events; no stream at all when null
     */
    public function __construct(
        private FeedTokenRepository $tokens,
        private CalendarRepository $calendar,
        private CalendarAccess $access,
        private ClockInterface $clock,
        private ?string $domain = null,
    ) {
    }

    public function isEnabled(): bool
    {
        return null !== $this->domain;
    }

    /**
     * A new secret for an account, in place of the one it had, to show once.
     *
     * @throws InputRefused when the identifier of the account cannot be kept
     */
    public function issue(string $person): string
    {
        $secret = sodium_bin2hex(random_bytes(32));
        $this->tokens->replace(new FeedToken($person, self::digest($secret), $this->clock->now()));

        return $secret;
    }

    public function revoke(string $person): void
    {
        $this->tokens->forget($person);
    }

    /**
     * When the secret of an account was issued, or null when it has none.
     */
    public function issuedAt(string $person): ?DateTimeImmutable
    {
        return $this->tokens->ofPerson($person)?->issuedAt;
    }

    /**
     * The stream a secret opens, from a month ago to a year ahead, or null when the secret is malformed, unknown or
     * revoked, or its account may no longer see the calendar.
     *
     * @param string $name the name of the calendar in the application that subscribes
     */
    public function read(string $secret, string $name): ?string
    {
        if (null === $this->domain || 1 !== preg_match('/^'.self::PATTERN.'$/D', $secret)) {
            return null;
        }

        $token = $this->tokens->byDigest(self::digest($secret));

        if (!$token instanceof FeedToken || !$this->access->mayFollow($token->person)) {
            return null;
        }

        $now = $this->clock->now();
        [$from, $to] = [$now->sub(new DateInterval('P1M')), $now->add(new DateInterval('P1Y'))];

        return new ICalendarWriter($this->domain)->write($this->calendar->between($from, $to, self::MAX_ENTRIES)->calendar, $from, $to, $now, $name);
    }

    private static function digest(string $secret): string
    {
        return hash('sha256', $secret);
    }
}
