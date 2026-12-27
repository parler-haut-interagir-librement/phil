<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application;

use Override;
use Phil\CommerceStorefrontBundle\Application\Contract\CustomerGroups;

final readonly class NoCustomerGroups implements CustomerGroups
{
    #[Override]
    public function groupsOf(?string $customer): array
    {
        return [];
    }
}
