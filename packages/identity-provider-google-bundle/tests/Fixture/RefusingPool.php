<?php

declare(strict_types=1);

namespace Phil\IdentityProviderGoogleBundle\Tests\Fixture;

use Override;
use Psr\Cache\CacheItemInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/**
 * A pool that reads like any other and writes nothing — a full Redis, a database gone read-only —, or, once `$saves`
 * is spent, stops writing.
 */
final class RefusingPool extends ArrayAdapter
{
    public function __construct(
        private int $saves = 0,
        private readonly bool $deletes = false,
    ) {
        parent::__construct();
    }

    #[Override]
    public function save(CacheItemInterface $item): bool
    {
        if ($this->saves < 1) {
            return false;
        }

        --$this->saves;

        return parent::save($item);
    }

    #[Override]
    public function deleteItem(mixed $key): bool
    {
        return $this->deletes && parent::deleteItem($key);
    }
}
