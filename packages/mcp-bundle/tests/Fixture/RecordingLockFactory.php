<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Fixture;

use Override;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\SharedLockInterface;

/**
 * A lock factory that keeps the resource, the ttl and the release on destruction of every lock it creates.
 */
final class RecordingLockFactory extends LockFactory
{
    /** @var list<array{string, float|null, bool}> */
    public array $created = [];

    #[Override]
    public function createLock(string $resource, ?float $ttl = 300.0, bool $autoRelease = true): SharedLockInterface
    {
        $this->created[] = [$resource, $ttl, $autoRelease];

        return parent::createLock($resource, $ttl, $autoRelease);
    }
}
