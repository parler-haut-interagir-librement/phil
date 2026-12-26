<?php

declare(strict_types=1);

namespace Phil\OrganizationsBundle\Tests\Fixtures;

use Override;
use Phil\ResourcePermissions\Contract\TupleScope;
use Phil\ResourcePermissions\Exception\UnscopedTuples;

/**
 * The partition a test acts in; null, outside any tenant.
 */
final class ChosenPartition implements TupleScope
{
    public function __construct(
        public ?string $partition = '',
    ) {
    }

    #[Override]
    public function partition(): string
    {
        return $this->partition ?? throw UnscopedTuples::because('No tenant is active.');
    }
}
