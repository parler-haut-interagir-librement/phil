<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp;

use InvalidArgumentException;

/**
 * The site as WebAuthn knows it: the relying party identifier its passkeys were registered under, the origins its pages
 * are served from, and how long a person has to answer.
 *
 * Each origin is HTTPS, or HTTP on `localhost` for development, and its host is the identifier or one of its
 * subdomains, as WebAuthn requires; a typing error is refused when the service is built rather than at the first
 * confirmation.
 */
final readonly class RelyingParty
{
    public const int MIN_TIMEOUT = 30;

    public const int MAX_TIMEOUT = 600;

    /**
     * @param string       $id      the relying party identifier, a host such as `example.com`
     * @param list<string> $origins the origins confirmations may come from, such as `https://example.com`
     * @param int          $timeout the seconds a challenge stays valid, from 30 to 600
     */
    public function __construct(
        public string $id,
        public array $origins,
        public int $timeout = 300,
    ) {
        if (1 !== preg_match('/^(?=.{1,253}$)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/D', $id)) {
            throw new InvalidArgumentException('The relying party identifier is a host in lower case, such as example.com.');
        }

        if ([] === $origins) {
            throw new InvalidArgumentException('A relying party has at least one origin.');
        }

        foreach ($origins as $origin) {
            $this->assertOrigin($origin);
        }

        if ($timeout < self::MIN_TIMEOUT || $timeout > self::MAX_TIMEOUT) {
            throw new InvalidArgumentException(\sprintf('The timeout lasts %d to %d seconds.', self::MIN_TIMEOUT, self::MAX_TIMEOUT));
        }
    }

    public function allows(string $origin): bool
    {
        return \in_array($origin, $this->origins, true);
    }

    private function assertOrigin(string $origin): void
    {
        if (1 !== preg_match('#^(https|http)://([a-z0-9.-]+)(?::([1-9][0-9]{0,4}))?$#D', $origin, $parts) || (int) ($parts[3] ?? '') > 65_535) {
            throw new InvalidArgumentException('An origin is a scheme, a host in lower case and an optional port, with nothing after.');
        }

        $host = $parts[2];

        if ('http' === $parts[1] && 'localhost' !== $host) {
            throw new InvalidArgumentException('An origin is HTTPS, or HTTP on localhost.');
        }

        if ($host !== $this->id && !str_ends_with($host, '.'.$this->id)) {
            throw new InvalidArgumentException(\sprintf('The origin %s is not on the relying party identifier %s.', $origin, $this->id));
        }
    }
}
