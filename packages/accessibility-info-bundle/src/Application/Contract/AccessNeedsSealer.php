<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Application\Contract;

use Phil\AccessibilityInfoBundle\Domain\Exception\UnreadableAccessNeeds;
use SensitiveParameter;

/**
 * Seals the needs of a participant, bound to a context, and opens them again: a sealed value moved to another row does
 * not open, since its context changed.
 */
interface AccessNeedsSealer
{
    public function seal(#[SensitiveParameter] string $plaintext, string $context): string;

    /**
     * @throws UnreadableAccessNeeds when the value was altered, sealed under another context or under another key
     */
    public function open(string $sealed, string $context): string;
}
