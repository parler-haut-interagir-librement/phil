<?php

declare(strict_types=1);

namespace Phil\Url\Exception;

use InvalidArgumentException;
use Phil\Url\ShownAddress;

/**
 * A text that is not a web address, or an address that is not of the type it is given.
 *
 * The message may reach a log: an address refused is shown by its origin alone, `/…` standing for its user
 * information, path, query and fragment, which often hold a secret or personal data — a password, a token, an e-mail
 * address —, without control characters, and cut to 100 characters, as `ShownAddress` shows it.
 */
final class InvalidUrl extends InvalidArgumentException implements UrlException
{
    /** The longest address a message shows, in characters. */
    public const int SHOWN_LENGTH = ShownAddress::MAX_LENGTH;

    public static function notAUrl(string $text): self
    {
        return new self(\sprintf('"%s" is not an http or https address.', ShownAddress::of($text)));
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
        return new self(\sprintf('%s is not a %s address.', ShownAddress::of($url), $type));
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

    public static function campaign(string $parameter, int $max): self
    {
        return new self(\sprintf('%s is a text of 1 to %d characters, without control characters.', $parameter, $max));
    }

    public static function trustedOrigin(string $origin): self
    {
        return new self(\sprintf('"%s" is not an origin: name the scheme and the host alone, with the port if any.', ShownAddress::of($origin)));
    }

    public static function publicSuffixList(): self
    {
        return new self('The public suffix list holds no rule.');
    }

    public static function leavesService(string $reference, string $origin): self
    {
        return new self(\sprintf('"%s" leaves the service at %s.', ShownAddress::of($reference), $origin));
    }
}
