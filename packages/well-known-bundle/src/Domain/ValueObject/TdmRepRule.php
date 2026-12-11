<?php

declare(strict_types=1);

namespace Phil\WellKnownBundle\Domain\ValueObject;

use Phil\WellKnownBundle\Domain\Exception\InvalidValue;

/**
 * One rule of `/.well-known/tdmrep.json` (W3C TDMRep, final report of 2024-05-10): whether the rights holder reserves the
 * text and data mining of the paths its location matches (article 4 of the EU directive 2019/790), and the policy under
 * which mining may be licensed.
 *
 * The location is a path pattern: `*` matches any run of characters, and `$` closes the pattern; every other character
 * is literal, so a `$` or a `*` of a path is written `%24` or `%2A`. A policy is read by agents only when the mining is
 * reserved, so a rule that does not reserve it takes none.
 */
final readonly class TdmRepRule
{
    public const int MAX_LENGTH = 2048;

    /** A path of RFC 3986 characters, `$` excepted, with `*` as wildcard and an optional `$` at its end. */
    private const string LOCATION = '~^/(?:[A-Za-z0-9\-._\~!&\'()*+,;=:@/]|%[0-9A-Fa-f]{2})*\$?$~D';

    /**
     * @throws InvalidValue when the location is not a path pattern, the policy not an https:// URL, or a policy is given
     *                      to a rule that does not reserve the mining
     */
    public function __construct(
        public string $location,
        public bool $reserved,
        public ?string $policy = null,
    ) {
        if (\strlen($location) > self::MAX_LENGTH || 1 !== preg_match(self::LOCATION, $location)) {
            throw InvalidValue::because(\sprintf('The location of a tdmrep.json rule is a path starting with "/", where "*" matches any characters and "$" ends the pattern; "%s" is not one.', $location));
        }

        if (null === $policy) {
            return;
        }

        if (!$reserved) {
            throw InvalidValue::because(\sprintf('The rule of "%s" does not reserve mining: agents read no policy for it.', $location));
        }

        if (!str_starts_with(strtolower($policy), 'https://') || \strlen($policy) <= 8 || \strlen($policy) > self::MAX_LENGTH || 1 === preg_match('/[^\x21-\x7E]/', $policy)) {
            throw InvalidValue::because(\sprintf('The policy of a tdmrep.json rule is an https:// URL of printable ASCII characters, %d at most; "%s" is not one.', self::MAX_LENGTH, $policy));
        }
    }

    /**
     * @return array{location: string, tdm-reservation: 0|1, tdm-policy?: string}
     */
    public function toArray(): array
    {
        $rule = ['location' => $this->location, 'tdm-reservation' => $this->reserved ? 1 : 0];

        if (null !== $this->policy) {
            $rule['tdm-policy'] = $this->policy;
        }

        return $rule;
    }
}
