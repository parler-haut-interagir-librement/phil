<?php

declare(strict_types=1);

namespace Phil\AnalyticsBundle\Tests\Unit\Fixture;

use Closure;
use Override;
use Psr\Cache\CacheItemInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/**
 * A pool that answers `false` to every save, as those of `symfony/cache` do when their server is down. It can run the
 * write of another server first.
 */
final class RefusingPool extends ArrayAdapter
{
    /**
     * @param Closure(CacheItemInterface): mixed|null $otherServer the value another server keeps in the item meanwhile
     */
    public function __construct(
        private readonly ?Closure $otherServer = null,
    ) {
        parent::__construct();
    }

    #[Override]
    public function save(CacheItemInterface $item): bool
    {
        if ($this->otherServer instanceof Closure) {
            parent::save($item->set(($this->otherServer)($item)));
        }

        return false;
    }
}
