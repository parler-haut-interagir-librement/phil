<?php

declare(strict_types=1);

namespace Phil\AiBundle\Tests\Unit\Fixture;

use Override;
use Symfony\Component\Semaphore\Key;
use Symfony\Component\Semaphore\PersistingStoreInterface;
use Throwable;

/**
 * A store of semaphores that notes what it is asked, and fails the renewals it is told to.
 */
final class RecordingSemaphoreStore implements PersistingStoreInterface
{
    /** @var list<string> */
    public array $calls = [];

    /**
     * @param list<Throwable|null> $renewals what each renewal throws, in order; those after succeed
     */
    public function __construct(
        private array $renewals = [],
    ) {
    }

    #[Override]
    public function save(Key $key, float $ttlInSecond): void
    {
        $this->calls[] = 'save '.$ttlInSecond;
    }

    #[Override]
    public function delete(Key $key): void
    {
        $this->calls[] = 'delete';
    }

    #[Override]
    public function exists(Key $key): bool
    {
        return true;
    }

    #[Override]
    public function putOffExpiration(Key $key, float $ttlInSecond): void
    {
        $this->calls[] = 'renew '.$ttlInSecond;
        $failure = array_shift($this->renewals);

        if ($failure instanceof Throwable) {
            throw $failure;
        }
    }
}
