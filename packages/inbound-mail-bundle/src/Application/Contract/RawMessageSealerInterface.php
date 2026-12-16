<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Application\Contract;

use SensitiveParameter;

/**
 * Seals the raw messages the filesystem store keeps, in a context it opens them in again.
 */
interface RawMessageSealerInterface
{
    public function seal(#[SensitiveParameter] string $content, string $context): string;

    /**
     * The content, or null when the sealed text was not sealed in that context, or cannot be opened anymore.
     */
    public function open(string $sealed, string $context): ?string;
}
