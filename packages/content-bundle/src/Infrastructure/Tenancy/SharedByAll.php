<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Infrastructure\Tenancy;

use Override;
use Phil\ContentBundle\Application\Contract\ContentTenant;

/**
 * Every kind is shared: an application without tenants.
 */
final readonly class SharedByAll implements ContentTenant
{
    #[Override]
    public function of(string $resourceKey): string
    {
        return '';
    }
}
