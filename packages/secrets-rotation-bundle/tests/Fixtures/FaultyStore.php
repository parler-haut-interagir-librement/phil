<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Tests\Fixtures;

use Closure;
use Phil\SecretsRotation\Contract\KeyRingStoreInterface;
use Phil\SecretsRotation\KeyRing;
use Phil\SecretsRotation\Store\InMemoryKeyRingStore;
use Throwable;

/**
 * A store in memory whose reads of a secret can fail, and that runs a callback once before its next save.
 */
final class FaultyStore implements KeyRingStoreInterface
{
    public readonly InMemoryKeyRingStore $rings;

    /** @var array<Throwable> by secret */
    public array $failures = [];

    public ?Closure $beforeSave = null;

    public function __construct()
    {
        $this->rings = new InMemoryKeyRingStore();
    }

    public function load(string $secret): ?KeyRing
    {
        if (isset($this->failures[$secret])) {
            throw $this->failures[$secret];
        }

        return $this->rings->load($secret);
    }

    public function save(KeyRing $ring): void
    {
        $beforeSave = $this->beforeSave;
        $this->beforeSave = null;

        if ($beforeSave instanceof Closure) {
            $beforeSave();
        }

        $this->rings->save($ring);
    }
}
