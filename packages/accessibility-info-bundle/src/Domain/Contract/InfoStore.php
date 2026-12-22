<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Domain\Contract;

use Phil\AccessibilityInfo\AccessibilityInfo;
use Phil\AccessibilityInfoBundle\Domain\ValueObject\InfoKey;

/**
 * The accessibility information of each venue or event, by its key.
 */
interface InfoStore
{
    public function find(InfoKey $key): ?AccessibilityInfo;

    /**
     * Writes the information of the key, replacing what it held.
     */
    public function save(InfoKey $key, AccessibilityInfo $info): void;

    public function remove(InfoKey $key): void;
}
