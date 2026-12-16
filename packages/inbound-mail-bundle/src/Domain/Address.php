<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Domain;

/**
 * An email address reduced to the form routes and stores compare: `local@domain` in lowercase, without angle brackets.
 *
 * Only the shape is read: one at sign, a local part of 1 to 64 printable ASCII characters without spaces, quotes,
 * commas or angle brackets, and a domain of 1 to 253 characters of letters, digits, hyphens and dots between labels.
 * Nothing is looked up; an address that passes is not trusted for it.
 */
final class Address
{
    public const int MAX_LOCAL_LENGTH = 64;

    public const int MAX_DOMAIN_LENGTH = 253;

    private const string LOCAL = '/^[!#-\'*+\-.\/0-9=?A-Z^-~]{1,64}$/D';

    private const string DOMAIN = '/^(?=.{1,253}$)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/D';

    /**
     * The address in lowercase, or null when it does not have the shape of one.
     */
    public static function normalize(string $address): ?string
    {
        $address = strtolower(trim($address));

        if (str_starts_with($address, '<') && str_ends_with($address, '>')) {
            $address = substr($address, 1, -1);
        }

        $at = strrpos($address, '@');

        if (false === $at) {
            return null;
        }

        $local = substr($address, 0, $at);
        $domain = substr($address, $at + 1);

        if (1 !== preg_match(self::LOCAL, $local) || 1 !== preg_match(self::DOMAIN, $domain)) {
            return null;
        }

        return $local.'@'.$domain;
    }

    /**
     * The local part of an address already normalized.
     */
    public static function local(string $address): string
    {
        return substr($address, 0, (int) strrpos($address, '@'));
    }

    /**
     * The domain of an address already normalized.
     */
    public static function domain(string $address): string
    {
        return substr($address, (int) strrpos($address, '@') + 1);
    }

    /**
     * Whether a domain is a domain name of letters, digits and hyphens, in lowercase.
     */
    public static function isDomain(string $domain): bool
    {
        return 1 === preg_match(self::DOMAIN, $domain);
    }
}
