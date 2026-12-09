<?php

declare(strict_types=1);

namespace Phil\VerificationMarks;

use Phil\VerificationMarks\Exception\InvalidMark;
use Uri\WhatWg\Url;

/**
 * A domain a subject claims, in its ASCII form: `Café.Example.` reads as `xn--caf-dma.example`. An address, a port, an
 * IP address, a name without a dot, and a label of more than 63 characters or starting or ending with "-" are refused.
 * Proving a domain proves that name only, never its subdomains.
 */
final class DomainName
{
    public const int MAX_LENGTH = 253;

    private function __construct()
    {
    }

    public static function of(string $domain): string
    {
        $domain = rtrim(trim($domain), '.');
        // Only a host is read: no character that would end it or start a port, a path, a query or user information. Any
        // byte not ASCII is left to the parser, whose IDNA refuses what is not a domain name.
        $host = 1 === preg_match('/^[^\/\\\\:?#@\s\[\]%]+$/D', $domain) ? Url::parse('https://'.$domain)?->getAsciiHost() : null;

        // The parser gives the host without any line break: no D modifier is needed.
        if (null === $host || \strlen($host) > self::MAX_LENGTH || 1 !== preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $host) || false !== filter_var($host, \FILTER_VALIDATE_IP)) {
            throw InvalidMark::because(\sprintf('A domain is a name of %d characters at most with at least one dot, such as "example.org", without scheme, port or path.', self::MAX_LENGTH));
        }

        return $host;
    }
}
