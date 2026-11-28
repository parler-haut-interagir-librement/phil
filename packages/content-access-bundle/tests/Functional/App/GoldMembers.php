<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Tests\Functional\App;

use DateTimeImmutable;
use Phil\ContentAccess\Entitlement\Entitlements;
use Phil\ContentAccess\Entitlement\Grant;

/**
 * A source of grants of the application, tagged by autoconfiguration, that counts its reads.
 */
final class GoldMembers implements Entitlements
{
    public int $reads = 0;

    public function grantsOf(string $subject): array
    {
        ++$this->reads;

        return 'ada' === $subject ? [new Grant('tier:gold', new DateTimeImmutable('2026-01-01 UTC'), null, 'membership')] : [];
    }
}
