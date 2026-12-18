<?php

declare(strict_types=1);

namespace Phil\McpBundle\Infrastructure\Lock;

use Closure;
use Override;
use Phil\McpBundle\Application\Contract\ApprovalLock;
use Symfony\Component\Lock\LockFactory;

/**
 * The lock of the approvals on symfony/lock: a store shared by the web servers of the site, Redis or a database, holds
 * it for all of them. One key for every approval, as the store keeps them under one index.
 */
final readonly class LockFactoryApprovalLock implements ApprovalLock
{
    public const string RESOURCE = 'phil_mcp.approvals';

    /**
     * @param float $ttl how many seconds the lock outlives a process that died holding it
     */
    public function __construct(
        private LockFactory $locks,
        private float $ttl = 30.0,
    ) {
    }

    #[Override]
    public function hold(Closure $critical): mixed
    {
        $lock = $this->locks->createLock(self::RESOURCE, $this->ttl, false);
        $lock->acquire(true);

        try {
            return $critical();
        } finally {
            $lock->release();
        }
    }
}
