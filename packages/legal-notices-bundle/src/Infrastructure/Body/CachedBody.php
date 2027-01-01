<?php

declare(strict_types=1);

namespace Phil\LegalNoticesBundle\Infrastructure\Body;

use Override;
use Phil\LegalNotices\Contract\BodyRenderer;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * The HTML of each body kept once it is rendered, its placeholders not yet filled: a policy of 50 KiB takes more than
 * 50 ms to convert and to purify. The pool is a child of `cache.system`, which every deployment clears: what an
 * earlier version of the purifier let through does not outlive its update.
 */
final readonly class CachedBody implements BodyRenderer
{
    public function __construct(
        private BodyRenderer $body,
        private CacheInterface $cache,
    ) {
    }

    #[Override]
    public function toHtml(string $format, string $body): string
    {
        return $this->cache->get(hash('sha256', $format."\0".$body), fn (): string => $this->body->toHtml($format, $body));
    }
}
