<?php

declare(strict_types=1);

namespace Phil\EmailAddressBundle\Tests\Unit\Infrastructure;

use Closure;
use Override;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\CacheItem;

/**
 * A pool that runs another call once, right after the first has read its item and before it writes it back: the
 * interleaving of two workers that receive a bounce at the same time.
 */
final class InterleavingPool extends ArrayAdapter
{
    private ?Closure $between = null;

    public function between(Closure $between): void
    {
        $this->between = $between;
    }

    #[Override]
    public function getItem(mixed $key): CacheItem
    {
        $item = parent::getItem($key);
        $between = $this->between;
        $this->between = null;

        if ($between instanceof Closure) {
            $between();
        }

        return $item;
    }
}
