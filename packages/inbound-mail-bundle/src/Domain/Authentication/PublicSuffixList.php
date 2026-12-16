<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Domain\Authentication;

use Phil\InboundMailBundle\Domain\Exception\InvalidPublicSuffixList;
use Uri\WhatWg\Url;

/**
 * The public suffix list (https://publicsuffix.org/list/), read from its text: the suffixes under which anyone may
 * register a name, so that the organizational domain of `news.example.co.uk` is `example.co.uk`, and two sites of one
 * hosting service (`a.github.io`, `b.github.io`) are two organizations. Its ICANN and private sections are both read,
 * the stricter choice. Rules in Unicode are compared in their ASCII form.
 */
final readonly class PublicSuffixList
{
    public const int MAX_BYTES = 4_194_304;

    /**
     * @param array<string, true> $rules      the plain rules
     * @param array<string, true> $wildcards  the rules `*.suffix`, by their suffix
     * @param array<string, true> $exceptions the rules `!name`, by their name
     */
    private function __construct(
        private array $rules,
        private array $wildcards,
        private array $exceptions,
    ) {
    }

    /**
     * @throws InvalidPublicSuffixList when the text holds no rule
     */
    public static function fromString(string $list): self
    {
        $rules = [];
        $wildcards = [];
        $exceptions = [];

        foreach (explode("\n", $list) as $line) {
            $rule = strtok(trim($line), " \t");

            if (false === $rule || str_starts_with($rule, '//')) {
                continue;
            }

            $exception = str_starts_with($rule, '!');
            $wildcard = str_starts_with($rule, '*.');
            $name = self::ascii(substr($rule, $exception ? 1 : ($wildcard ? 2 : 0)));

            if (null === $name) {
                continue;
            }

            if ($exception) {
                // An exception names a domain under a wildcard: one without a parent to give is no rule.
                if (str_contains($name, '.')) {
                    $exceptions[$name] = true;
                }
            } elseif ($wildcard) {
                $wildcards[$name] = true;
            } else {
                $rules[$name] = true;
            }
        }

        if ([] === $rules + $wildcards) {
            throw InvalidPublicSuffixList::because('The public suffix list holds no rule.');
        }

        return new self($rules, $wildcards, $exceptions);
    }

    /**
     * @throws InvalidPublicSuffixList when the file cannot be read, is larger than `MAX_BYTES` or holds no rule
     */
    public static function fromFile(string $path): self
    {
        $list = is_file($path) ? @file_get_contents($path, length: self::MAX_BYTES + 1) : false;

        if (false === $list) {
            throw InvalidPublicSuffixList::because(\sprintf('The public suffix list "%s" cannot be read.', $path));
        }

        if (\strlen($list) > self::MAX_BYTES) {
            throw InvalidPublicSuffixList::because(\sprintf('The public suffix list "%s" is larger than %d bytes.', $path, self::MAX_BYTES));
        }

        return self::fromString($list);
    }

    /**
     * The public suffix of a domain: the longest rule it matches, an exception rule giving its parent, or else its
     * last label.
     */
    public function publicSuffix(string $domain): string
    {
        $labels = explode('.', strtolower(rtrim($domain, '.')));
        $count = \count($labels);

        foreach (array_keys($labels) as $start) {
            $suffix = implode('.', \array_slice($labels, $start));

            if (isset($this->exceptions[$suffix])) {
                return implode('.', \array_slice($labels, $start + 1));
            }

            if (isset($this->rules[$suffix]) || isset($this->wildcards[implode('.', \array_slice($labels, $start + 1))])) {
                return $suffix;
            }
        }

        return $labels[$count - 1];
    }

    /**
     * The organizational domain: the public suffix and one label more; null when the domain is itself a public suffix,
     * which no organization owns.
     */
    public function organizationalDomain(string $domain): ?string
    {
        $domain = strtolower(rtrim($domain, '.'));
        $suffix = $this->publicSuffix($domain);

        if ($suffix === $domain) {
            return null;
        }

        $labels = explode('.', substr($domain, 0, -\strlen($suffix) - 1));

        return $labels[\count($labels) - 1].'.'.$suffix;
    }

    private static function ascii(string $name): ?string
    {
        // Only a name: what would make the URL read another host, or another rule, is refused.
        if (1 !== preg_match('~^[^*!/?#:@\\\\\s]+\z~u', $name)) {
            return null;
        }

        $host = Url::parse('http://'.$name)?->getAsciiHost();

        return '' === $host ? null : $host;
    }
}
