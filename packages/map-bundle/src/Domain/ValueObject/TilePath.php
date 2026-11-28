<?php

declare(strict_types=1);

namespace Phil\MapBundle\Domain\ValueObject;

use Phil\MapBundle\Domain\Exception\InvalidMap;
use Phil\Url\Url;

/**
 * The template of the tiles the proxy asks for, relative to the base address of its HTTP client: a path with `{z}`,
 * `{x}` and `{y}`, and perhaps a query, that a scoped client puts after its `base_uri` — and after each of the
 * `retry_failed.base_uris` it tries in turn when a request fails.
 *
 * A path never names a host: no scheme, no `//` at its start, no backslash, no fragment, no `.` nor `..` segment, written
 * plainly or escaped, and only the characters RFC 3986 allows in a path and a query, ASCII without spaces. The address
 * the client resolves it to is read by phil/url when the tile answers.
 */
final readonly class TilePath
{
    private const array PLACEHOLDERS = ['{z}', '{x}', '{y}'];

    /** Letters, digits, the unreserved and sub-delimiter characters, `:`, `@`, `/`, `?`, and escapes of two hex digits. */
    private const string CHARACTERS = "~\\A(?:[A-Za-z0-9\\-._\\~!$&'()*+,;=:@/?]|%[0-9A-Fa-f]{2})+\\z~";

    private function __construct(
        public string $template,
    ) {
    }

    /**
     * @throws InvalidMap when the template lacks a placeholder, is longer than an address, holds a character a path cannot,
     *                    names a scheme or a host, or climbs with a dot segment
     */
    public static function of(string $template): self
    {
        foreach (self::PLACEHOLDERS as $placeholder) {
            if (!str_contains($template, $placeholder)) {
                throw InvalidMap::because(\sprintf('The tile path "%s" has no "%s".', $template, $placeholder));
            }
        }

        if (\strlen($template) > Url::MAX_LENGTH) {
            throw InvalidMap::because(\sprintf('A tile path is %d characters at most.', Url::MAX_LENGTH));
        }

        $sample = str_replace(self::PLACEHOLDERS, '0', $template);

        if (1 !== preg_match(self::CHARACTERS, $sample)) {
            throw InvalidMap::because(\sprintf('The tile path "%s" holds a character a relative path cannot: a space, a backslash, a fragment, a brace or a letter outside ASCII.', $template));
        }

        if (str_starts_with($sample, '//')) {
            throw InvalidMap::because(\sprintf('The tile path "%s" names a host: the base address of the client names it.', $template));
        }

        $path = explode('?', $sample, 2)[0];
        $segments = explode('/', $path);

        if (str_contains($segments[0], ':')) {
            throw InvalidMap::because(\sprintf('The tile path "%s" names a scheme: the base address of the client names it.', $template));
        }

        foreach ($segments as $segment) {
            if (\in_array(rawurldecode($segment), ['.', '..'], true)) {
                throw InvalidMap::because(\sprintf('The tile path "%s" holds a dot segment, which leaves the path of the base address.', $template));
            }
        }

        return new self($template);
    }

    /**
     * The path of one tile.
     */
    public function path(int $zoom, int $x, int $y): string
    {
        return str_replace(self::PLACEHOLDERS, [(string) $zoom, (string) $x, (string) $y], $this->template);
    }
}
