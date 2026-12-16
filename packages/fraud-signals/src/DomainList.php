<?php

declare(strict_types=1);

namespace Phil\FraudSignals;

use Phil\FraudSignals\Exception\InvalidConfiguration;
use Phil\FraudSignals\Exception\InvalidList;

/**
 * A list of email domains: disposable address services, or any list the application keeps. A domain matches itself and
 * its subdomains: `mailinator.com` covers `eu.mailinator.com`. The package distributes no list.
 *
 * The text holds one domain per line, its first word, in ASCII (an internationalized domain in its `xn--` form); a line
 * that starts with `#` is a comment, as is what follows `#` on a line.
 */
final readonly class DomainList
{
    public const int MAX_BYTES = 4 * 1024 * 1024;

    public const int MAX_DOMAINS = 200_000;

    public const int MAX_DOMAIN_LENGTH = 253;

    /**
     * @param array<string, string> $domains the domains, by themselves
     */
    private function __construct(private array $domains)
    {
    }

    /**
     * @param int $maxDomains the distinct domains the list may hold, from 1 to 200 000: an application may lower the bound
     *
     * @throws InvalidList          when the text is too long, holds too many domains or a line that is not a domain
     * @throws InvalidConfiguration when the bound is out of 1 to 200 000
     */
    public static function fromText(string $text, int $maxDomains = self::MAX_DOMAINS): self
    {
        Weight::check($maxDomains, 1, self::MAX_DOMAINS, 'bound of the domains of a list');

        if (\strlen($text) > self::MAX_BYTES) {
            throw new InvalidList(\sprintf('The list is longer than %d bytes.', self::MAX_BYTES));
        }

        $domains = [];

        foreach (explode("\n", $text) as $index => $line) {
            $content = trim(substr($line, 0, strcspn($line, '#')));
            $domain = strtolower(rtrim(substr($content, 0, strcspn($content, " \t\v\f\r")), '.'));

            if ('' === $domain) {
                continue;
            }

            if (\strlen($domain) > self::MAX_DOMAIN_LENGTH || 1 !== preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)*$/', $domain)) {
                throw new InvalidList(\sprintf('Line %d holds no domain.', $index + 1), $index + 1);
            }

            $domains[$domain] = $domain;

            if (\count($domains) > $maxDomains) {
                throw new InvalidList(\sprintf('The list holds more than %d domains.', $maxDomains));
            }
        }

        return new self($domains);
    }

    /**
     * Whether the domain of the email address, or one of its parents, is on the list.
     */
    public function containsEmail(string $email): bool
    {
        $at = strrpos($email, '@');

        if (false === $at) {
            return false;
        }

        $domain = rtrim(strtolower(substr($email, $at + 1)), '.');

        while (!isset($this->domains[$domain])) {
            $dot = strpos($domain, '.');

            if (false === $dot) {
                return false;
            }

            $domain = substr($domain, $dot + 1);
        }

        return true;
    }

    /**
     * The number of distinct domains on the list.
     */
    public function count(): int
    {
        return \count($this->domains);
    }
}
