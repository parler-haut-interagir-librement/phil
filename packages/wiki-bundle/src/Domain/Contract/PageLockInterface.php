<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Domain\Contract;

use Phil\WikiBundle\Domain\Model\Page;
use Phil\WikiBundle\Domain\Model\Revision;

/**
 * What a `WikiRepositoryInterface` shared by several processes also implements, so that two saves of one page at once
 * wait for each other. Without it, the second of two simultaneous saves may write over the first.
 */
interface PageLockInterface
{
    /**
     * Inside `transactional()`, locks the page until the transaction ends, then reads it and its latest revision again
     * from the store, into the objects already loaded; null when the page is gone.
     */
    public function lockLatest(Page $page): ?Revision;
}
