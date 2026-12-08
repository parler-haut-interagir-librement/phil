<?php

declare(strict_types=1);

namespace Phil\WellKnownBundle\Domain\ValueObject;

use Phil\WellKnownBundle\Domain\Exception\InvalidValue;

/**
 * The MTA-STS policy of a mail domain (RFC 8461): whether senders must reach its MX hosts over valid TLS, which hosts,
 * and for how long they keep the policy.
 *
 * `enforce` and `testing` name at least one MX pattern: a host name, or `*.` and a domain for the hosts one label below
 * it. `none` withdraws the policy and may name none. The patterns are kept in lowercase.
 */
final readonly class MtaStsPolicy
{
    public const string ENFORCE = 'enforce';

    public const string TESTING = 'testing';

    public const string NONE = 'none';

    public const array MODES = [self::ENFORCE, self::TESTING, self::NONE];

    /** RFC 8461, section 3.2: about one year. */
    public const int MAX_AGE_LIMIT = 31_557_600;

    /** One week, the lower end of the lifetime the RFC recommends. */
    public const int DEFAULT_MAX_AGE = 604_800;

    private const string MX_PATTERN = '/^(?:\*\.)?(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D';

    /** @var list<string> */
    public array $mx;

    /**
     * @param list<string> $mx
     *
     * @throws InvalidValue when the mode, a pattern or the lifetime is not one the RFC takes
     */
    public function __construct(
        public string $mode,
        array $mx,
        public int $maxAge = self::DEFAULT_MAX_AGE,
    ) {
        if (!\in_array($mode, self::MODES, true)) {
            throw InvalidValue::because(\sprintf('The mode of an MTA-STS policy is enforce, testing or none; "%s" is not one.', $mode));
        }

        if ($maxAge < 0 || $maxAge > self::MAX_AGE_LIMIT) {
            throw InvalidValue::because(\sprintf('The max_age of an MTA-STS policy is from 0 to %d seconds; %d is not.', self::MAX_AGE_LIMIT, $maxAge));
        }

        if ([] === $mx && self::NONE !== $mode) {
            throw InvalidValue::because(\sprintf('An MTA-STS policy in %s mode names at least one MX host.', $mode));
        }

        $this->mx = array_map($this->pattern(...), $mx);
    }

    /**
     * The policy file, its lines ended by CRLF as the RFC writes them.
     */
    public function toString(): string
    {
        $lines = ['version: STSv1', 'mode: '.$this->mode];

        foreach ($this->mx as $pattern) {
            $lines[] = 'mx: '.$pattern;
        }

        $lines[] = 'max_age: '.$this->maxAge;

        return implode("\r\n", $lines)."\r\n";
    }

    /**
     * @throws InvalidValue when the pattern is not a host name, with at most a leading wildcard
     */
    private function pattern(string $pattern): string
    {
        $lowercase = strtolower($pattern);

        if (\strlen($lowercase) > 253 || 1 !== preg_match(self::MX_PATTERN, $lowercase)) {
            throw InvalidValue::because(\sprintf('An MX pattern of MTA-STS is a host name, such as "mail.example.com" or "*.example.net"; "%s" is not one.', $pattern));
        }

        return $lowercase;
    }
}
