<?php

declare(strict_types=1);

namespace Phil\FeedImport\State;

use DateInterval;
use DateTimeImmutable;
use Phil\FeedImport\Exception\InvalidLimits;

/**
 * When a source is read again, spacing the reads of a feed that does not change and of one that fails, since an
 * importer reads other people's servers:
 *
 * - a source never checked is due;
 * - a source that works is read `interval` seconds after its last check, or after the `ttl` its feed asks for when
 *   that is longer; each read in a row that finds nothing new doubles the delay, up to `idle` seconds — a quiet feed
 *   is read less and less often, never less than once in `idle`, and as often as before once it changes;
 * - a source that fails is read `retry` seconds later, doubled for each failure in a row past the first, up to
 *   `backoff` seconds;
 * - a source that asked, by `Retry-After`, not to be read before a moment is not read before it.
 *
 * Every delay is held between `MIN_SECONDS` and `MAX_SECONDS`.
 */
final readonly class RefreshPolicy
{
    public const int MIN_SECONDS = 60;

    public const int MAX_SECONDS = 7 * 86_400;

    public function __construct(
        public int $interval = 3_600,
        public int $idle = 86_400,
        public int $retry = 300,
        public int $backoff = 86_400,
    ) {
        foreach (['The interval of a refresh' => $interval, 'The longest delay of a quiet feed' => $idle, 'The first retry of a refresh' => $retry, 'The longest retry of a refresh' => $backoff] as $what => $seconds) {
            if ($seconds < self::MIN_SECONDS || $seconds > self::MAX_SECONDS) {
                throw InvalidLimits::outOfRange($what, $seconds, self::MIN_SECONDS, self::MAX_SECONDS);
            }
        }

        if ($idle < $interval) {
            throw InvalidLimits::outOfRange('The longest delay of a quiet feed', $idle, $interval, self::MAX_SECONDS);
        }

        if ($backoff < $retry) {
            throw InvalidLimits::outOfRange('The longest retry of a refresh', $backoff, $retry, self::MAX_SECONDS);
        }
    }

    /**
     * When the source is next due, or null when it was never checked.
     */
    public function nextAt(?SourceState $state): ?DateTimeImmutable
    {
        $checkedAt = $state?->checkedAt;

        if (!$state instanceof SourceState || !$checkedAt instanceof DateTimeImmutable) {
            return null;
        }

        if ($state->isFailing()) {
            $delay = min($this->backoff, $this->retry << min(20, $state->failures - 1));
        } else {
            $base = null === $state->ttl ? $this->interval : max($this->interval, min(self::MAX_SECONDS, $state->ttl));
            $delay = max($base, min($this->idle, $base << min(20, $state->unchangedReads)));
        }

        $next = $checkedAt->add(new DateInterval(\sprintf('PT%dS', $delay)));
        $retryAt = $state->retryAt;

        return $retryAt instanceof DateTimeImmutable ? max($retryAt, $next) : $next;
    }

    public function isDue(?SourceState $state, DateTimeImmutable $now): bool
    {
        $next = $this->nextAt($state);

        return !$next instanceof DateTimeImmutable || $next <= $now;
    }
}
