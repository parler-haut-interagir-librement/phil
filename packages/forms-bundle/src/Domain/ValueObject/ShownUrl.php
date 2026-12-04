<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Domain\ValueObject;

/**
 * A webhook URL as a message shows it: its origin alone — the scheme, the host and the port —, `/…` standing for
 * whatever followed, user information, path, query or fragment, where a receiver keeps its secret. A root path alone,
 * `/`, stays; a text that is no URL is `…`. Control characters are left out, and the result is cut to 100
 * characters.
 *
 * @internal the messages of the bundle
 */
final readonly class ShownUrl
{
    public const int MAX_LENGTH = 100;

    private function __construct()
    {
    }

    public static function of(string $url): string
    {
        $url = (string) preg_replace('/[\x00-\x1F\x7F]++/', '', $url);

        if (1 !== preg_match('~^([a-z][a-z0-9+.\-]*+://)(?:([^/\\\\?#]*)@)?([^/\\\\?#@]*+)(.*+)$~is', $url, $match)) {
            return '' === $url ? '' : '…';
        }

        $hidden = '' !== $match[2] || ('' !== $match[4] && '/' !== $match[4]);

        return mb_substr($match[1].$match[3].($hidden ? '/…' : $match[4]), 0, self::MAX_LENGTH);
    }

    /**
     * A text, such as the message of a transport error, with each URL in it shown so, on one line.
     */
    public static function in(string $text): string
    {
        return (string) preg_replace_callback(
            '~\b[a-z][a-z0-9+.\-]*+://[^\s"\'<>]++~i',
            static fn (array $match): string => self::of($match[0]),
            (string) preg_replace('/[\x00-\x1F\x7F]++/', ' ', $text),
        );
    }
}
