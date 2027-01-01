<?php

declare(strict_types=1);

namespace Phil\Url;

/**
 * An address as a message or a log shows it: its origin alone — the scheme, the host and the port —, `/…` standing
 * for whatever followed, user information, path, query or fragment. A private calendar feed, a signed link or a
 * webhook keeps its secret in any of them, an e-mail address and a token in the path of a feed among them; the origin
 * still tells which service failed. A root path alone, `/`, stays. A text without `//` keeps what comes before its
 * first `/`, `\`, `?` or `#`, without user information: `example.com/…`, `/…` for a path of a site, and `mailto:…`
 * for a scheme without a host. Control characters are left out, and the result is cut to 100 characters.
 *
 * The text is shown, never read: it need not be an address `Url` accepts, so that a refused address is shown so too.
 */
final class ShownAddress
{
    /** The longest address a message shows, in characters. */
    public const int MAX_LENGTH = 100;

    private function __construct()
    {
    }

    public static function of(string $address): string
    {
        $address = (string) preg_replace('/[\x00-\x1F\x7F]++/', '', $address);

        if (1 === preg_match('~^((?:[a-z][a-z0-9+.\-]*+:)?//)([^/\\\\?#]*+)(.*+)~i', $address, $match)) {
            return self::cut($match[1], $match[2], $match[3]);
        }

        if (1 === preg_match('~^[a-z][a-z0-9+.\-]*+:~i', $address, $match) && $match[0] !== $address) {
            return mb_substr($match[0].'…', 0, self::MAX_LENGTH);
        }

        preg_match('~^([^/\\\\?#]*+)(.*+)~', $address, $match);

        return self::cut('', $match[1] ?? '', $match[2] ?? '');
    }

    /**
     * A text, such as the message of a transport error, with each address in it shown so, on one line.
     *
     * An apostrophe may belong to an address: it ends one only when another opened it, and no more of the address
     * follows.
     */
    public static function in(string $text): string
    {
        return (string) preg_replace_callback(
            '~(?<quote>(?<=\'))?\b[a-z][a-z0-9+.\-]*+://(?:[^\s"\'<>]|(?(quote)\'(?![\s"<>]|[.,;:!?)\]]*+(?:\s|$))|\'))++~i',
            static fn (array $match): string => self::of($match[0]),
            (string) preg_replace('/[\x00-\x1F\x7F]++/', ' ', $text),
        );
    }

    private static function cut(string $scheme, string $authority, string $rest): string
    {
        $at = strrpos($authority, '@');
        $host = false === $at ? $authority : substr($authority, $at + 1);
        $hidden = false !== $at || ('' !== $rest && '/' !== $rest);

        return mb_substr($scheme.$host.($hidden ? '/…' : $rest), 0, self::MAX_LENGTH);
    }
}
