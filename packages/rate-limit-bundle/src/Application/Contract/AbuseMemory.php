<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Application\Contract;

/**
 * The reports of abuse logged lately, so that one client repeating one abuse makes one line a window.
 */
interface AbuseMemory
{
    /**
     * Whether the fingerprint is new for the window, remembering it for `$seconds` when it is.
     *
     * @param string $fingerprint never a raw address nor an identifier in clear
     * @param int    $seconds     one or more
     */
    public function isNew(string $fingerprint, int $seconds): bool;
}
