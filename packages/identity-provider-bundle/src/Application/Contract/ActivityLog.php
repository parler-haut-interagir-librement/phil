<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Application\Contract;

use DateTimeImmutable;
use Phil\IdentityProviderBundle\Application\Activity\ActivityEntry;

/**
 * Reads back the events the bundle wrote about an account. The bundle reads `phil/audit-bundle` when it writes there;
 * an application that writes its own trail through an `AuditRecorder` reads it back through this port.
 */
interface ActivityLog
{
    /**
     * The events of the account since that instant, the latest first, read lazily: the caller stops when it has
     * enough, and the rest is never read.
     *
     * @return iterable<ActivityEntry>
     */
    public function entries(string $accountId, DateTimeImmutable $since): iterable;
}
