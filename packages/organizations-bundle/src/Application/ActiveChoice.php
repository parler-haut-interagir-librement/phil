<?php

declare(strict_types=1);

namespace Phil\OrganizationsBundle\Application;

use Phil\OrganizationsBundle\Domain\ValueObject\MemberId;
use Phil\OrganizationsBundle\Domain\ValueObject\OrganizationId;

/**
 * What a member chose to act in: an organization, and one of their roles or all of them. It grants nothing by itself.
 */
final readonly class ActiveChoice
{
    public function __construct(
        public MemberId $memberId,
        public OrganizationId $organizationId,
        public ?string $role = null,
    ) {
    }
}
