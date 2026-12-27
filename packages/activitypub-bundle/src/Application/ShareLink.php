<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application;

use Phil\ActivitypubBundle\Domain\Exception\InvalidDocument;
use Phil\ActivitypubBundle\Domain\Exception\InvalidHandle;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Handle;

/**
 * The address by which a reader shares a page from their own server: `https://server/share?text=`, that Mastodon, Mbin
 * and most of the others answer.
 */
final readonly class ShareLink
{
    public const int MAX_TITLE_LENGTH = 300;

    /** @var list<string> */
    private array $hosts;

    /**
     * @param list<string> $hosts the hosts of the site, whose pages alone are shared
     */
    public function __construct(array $hosts)
    {
        $this->hosts = array_map(strtolower(...), $hosts);
    }

    /**
     * The page to share, null when it is not one of the site.
     */
    public function page(string $url): ?Address
    {
        try {
            $page = Address::of($url, 'url');
        } catch (InvalidDocument) {
            return null;
        }

        return \in_array($page->host, $this->hosts, true) ? $page : null;
    }

    /**
     * @param string $server what the reader typed: `mastodon.social`, `https://mastodon.social/@me`, `@me@mastodon.social`
     *
     * @return ?string null when no server can be read in it
     */
    public function to(string $server, Address $page, string $title): ?string
    {
        $server = trim($server);

        try {
            $host = str_contains($server, '@') && !str_contains($server, '/') ? Handle::fromString($server)->host : Address::of(str_contains($server, '://') ? $server : 'https://'.$server, 'server')->host;
            $target = Address::of('https://'.$host.'/share', 'server');
        } catch (InvalidDocument|InvalidHandle) {
            return null;
        }

        if (!str_contains($target->host, '.')) {
            return null;
        }

        $text = trim(mb_substr(trim($title), 0, self::MAX_TITLE_LENGTH)."\n".$page->value);

        return $target->value.'?text='.rawurlencode($text);
    }
}
