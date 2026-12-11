<?php

declare(strict_types=1);

namespace Phil\SafeHttp;

use DateTimeImmutable;
use DateTimeZone;
use Phil\SafeHttp\Exception\InvalidLimits;

/**
 * When a request that failed is sent again: at most `MAX` more times, only for a request that sends nothing twice by
 * being sent again, after a transport error or an answer of `429`, `502`, `503` or `504`, and only while the wait fits in
 * what remains of the whole duration of the read.
 *
 * The wait before retry `n` (counted from 0) is drawn at random between 0 and `min(maxDelay, baseDelay × 2ⁿ)`, the
 * "full jitter" of exponential backoff: clients that failed together do not all come back together. A `Retry-After` of
 * a `429` or a `503` replaces that draw, as RFC 9110 § 10.2.3 asks; one longer than the time that remains ends the
 * retries.
 */
final readonly class Retries
{
    /** More attempts only pile up on a third party that already struggles. */
    public const int MAX = 2;

    public const float MAX_DELAY = 30.0;

    /** The answers that say the third party may answer later: too many requests, a gateway or the service unavailable. */
    private const array RETRIED = [429, 502, 503, 504];

    /** The answers whose `Retry-After` says when to come back (RFC 9110 § 10.2.3, RFC 6585 § 4). */
    private const array RETRY_AFTER = [429, 503];

    /** The idempotent methods of RFC 9110 § 9.2.2 that change something or read; `OPTIONS` is left to the caller. */
    private const array IDEMPOTENT = ['GET', 'HEAD', 'PUT', 'DELETE'];

    /** The IMF-fixdate of RFC 9110 § 5.6.7, always in GMT; the obsolete forms fall back to the backoff. */
    private const string HTTP_DATE = 'D, d M Y H:i:s \G\M\T';

    private const string HTTP_DATE_SHAPE = '/^[ \t]*+[A-Z][a-z]{2}, \d{2} [A-Z][a-z]{2} \d{4} \d{2}:\d{2}:\d{2} GMT[ \t]*+$/D';

    public function __construct(
        public int $max = 0,
        public float $baseDelay = 0.2,
        public float $maxDelay = 2.0,
    ) {
        if ($max < 0 || $max > self::MAX) {
            throw InvalidLimits::outOfRange('The retries', $max, 0, self::MAX);
        }

        if ($baseDelay < 0.001 || $baseDelay > self::MAX_DELAY) {
            throw InvalidLimits::outOfRange('The base delay of the retries', $baseDelay, 0.001, self::MAX_DELAY);
        }

        if ($maxDelay < $baseDelay || $maxDelay > self::MAX_DELAY) {
            throw InvalidLimits::outOfRange('The longest delay of the retries', $maxDelay, $baseDelay, self::MAX_DELAY);
        }
    }

    /**
     * Whether a request may be sent again: of an idempotent method, or carrying an `Idempotency-Key`, which the third
     * party reads to answer a second request as it answered the first.
     *
     * @param array<string, string> $headers the request's own headers, by name in any case
     */
    public function allows(string $method, array $headers): bool
    {
        if (0 === $this->max) {
            return false;
        }

        if (\in_array($method, self::IDEMPOTENT, true)) {
            return true;
        }

        return \in_array('idempotency-key', array_map(strtolower(...), array_keys($headers)), true);
    }

    public function retriesStatus(int $status): bool
    {
        return \in_array($status, self::RETRIED, true);
    }

    /**
     * The seconds to wait before retry `$retry`, counted from 0: the `Retry-After` of a `429` or a `503` when it is
     * readable, a random share of the exponential backoff otherwise.
     *
     * @param float $random a draw in [0, 1)
     */
    public function delay(int $retry, float $random, ?int $status = null, ?string $retryAfter = null, ?DateTimeImmutable $now = null): float
    {
        if (null !== $retryAfter && \in_array($status, self::RETRY_AFTER, true)) {
            $seconds = $this->retryAfter($retryAfter, $now);

            if (null !== $seconds) {
                return $seconds;
            }
        }

        return $random * min($this->maxDelay, $this->baseDelay * 2 ** $retry);
    }

    /**
     * A `Retry-After` value: delay-seconds, or an HTTP date counted from now and never below 0; null when it is neither.
     */
    private function retryAfter(string $value, ?DateTimeImmutable $now): ?float
    {
        // Optional white space around the value, as RFC 9110 § 5.6.3 allows it; a float cast ignores it.
        if (1 === preg_match('/^[ \t]*+\d{1,9}[ \t]*+$/D', $value)) {
            return (float) $value;
        }

        // The shape is checked first: createFromFormat() throws on a NUL byte, and reads what follows the format loosely.
        if (!$now instanceof DateTimeImmutable || 1 !== preg_match(self::HTTP_DATE_SHAPE, $value)) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat(self::HTTP_DATE, trim($value, " \t"), new DateTimeZone('UTC'));

        if (false === $date) {
            return null;
        }

        return max(0.0, (float) ($date->getTimestamp() - $now->getTimestamp()));
    }
}
