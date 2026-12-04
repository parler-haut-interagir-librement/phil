<?php

declare(strict_types=1);

namespace Phil\Url\Exception;

use InvalidArgumentException;

/**
 * A text that is not a web address, or an address that is not of the type it is given.
 *
 * The message may reach a log: an address refused is shown without its user information, query and fragment, which
 * often hold a secret or personal data — a password, a token, an e-mail address —, `…@` standing for the user
 * information and `?…` for a query or a fragment left out, without control characters, and cut to 100 characters.
 */
final class InvalidUrl extends InvalidArgumentException implements UrlException
{
    /** The longest address a message shows, in characters. */
    public const int SHOWN_LENGTH = 100;

    public static function notAUrl(string $text): self
    {
        return new self(\sprintf('"%s" is not an http or https address.', self::shown($text)));
    }

    public static function credentials(): self
    {
        return new self('A web address carries no user name nor password.');
    }

    public static function host(string $host): self
    {
        return new self(\sprintf('"%s" is not a host name.', mb_substr($host, 0, 100)));
    }

    public static function port(int $port): self
    {
        return new self(\sprintf('%d is not a port a web address can name.', $port));
    }

    public static function tooLong(int $length): self
    {
        return new self(\sprintf('A web address is 2048 characters at most; this one is %d.', $length));
    }

    public static function notOfType(string $url, string $type): self
    {
        return new self(\sprintf('%s is not a %s address.', self::shown($url), $type));
    }

    public static function serviceHost(string $host): self
    {
        return new self(\sprintf('"%s" is not a host a service can be declared on: name the host alone.', mb_substr($host, 0, 100)));
    }

    public static function tooManyServiceHosts(int $count, int $max): self
    {
        return new self(\sprintf('%d service hosts are declared; %d at most.', $count, $max));
    }

    public static function undeclaredServiceHost(string $host): self
    {
        return new self(\sprintf('"%s" is not a declared service host.', mb_substr($host, 0, 100)));
    }

    public static function leavesService(string $reference, string $origin): self
    {
        return new self(\sprintf('"%s" leaves the service at %s.', self::shown($reference), $origin));
    }

    /**
     * The address as a message shows it: without user information, query nor fragment, nor control characters.
     */
    private static function shown(string $address): string
    {
        $shown = (string) preg_replace(['/[\x00-\x1F\x7F]++/', '/[?#].*+$/s', '~^((?:[a-z][a-z0-9+.\-]*+:)?//)[^/@]*+@~i'], ['', '?…', '$1…@'], $address);

        return mb_substr($shown, 0, self::SHOWN_LENGTH);
    }
}
