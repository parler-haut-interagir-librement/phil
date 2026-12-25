<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Domain\Contract;

use Phil\NewsletterBundle\Domain\Enum\SuppressionReason;
use Phil\NewsletterBundle\Domain\ValueObject\Site;

/**
 * The addresses never to mail again — bounced, complained —, kept as a keyed hash, so that the list outlives an
 * erasure without keeping the address.
 */
interface SuppressionRepository
{
    /**
     * Suppresses an address; one already suppressed keeps its first reason.
     */
    public function suppress(Site $site, string $emailKey, SuppressionReason $reason): void;

    /**
     * Why an address is suppressed; `null` when it is not, or for a reason this version does not know.
     */
    public function reason(Site $site, string $emailKey): ?SuppressionReason;

    public function isSuppressed(Site $site, string $emailKey): bool;
}
