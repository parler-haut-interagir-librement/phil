<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Infrastructure\Memory;

use Override;
use Phil\AccessibilityInfo\AccessibilityInfo;
use Phil\AccessibilityInfoBundle\Domain\Contract\InfoStore;
use Phil\AccessibilityInfoBundle\Domain\ValueObject\InfoKey;

/**
 * The information kept for the life of the process: for the tests, and for an application that fills it at boot.
 */
final class InMemoryInfoStore implements InfoStore
{
    /** @var array<string, AccessibilityInfo> */
    private array $infos = [];

    #[Override]
    public function find(InfoKey $key): ?AccessibilityInfo
    {
        return $this->infos[$key->value] ?? null;
    }

    #[Override]
    public function save(InfoKey $key, AccessibilityInfo $info): void
    {
        $this->infos[$key->value] = $info;
    }

    #[Override]
    public function remove(InfoKey $key): void
    {
        unset($this->infos[$key->value]);
    }
}
