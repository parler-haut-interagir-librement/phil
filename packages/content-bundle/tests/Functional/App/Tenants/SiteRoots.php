<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Functional\App\Tenants;

use Override;
use Phil\ContentBundle\Application\Content\ContentRootFactory;
use Phil\ContentBundle\Domain\Content\ContentRoot;
use Phil\ContentBundle\Tests\Functional\App\Tenants\Entity\SharedPage;
use Phil\ContentBundle\Tests\Functional\App\Tenants\Entity\SiteHome;
use Phil\ContentBundle\Tests\Functional\App\Tenants\Entity\SitePage;
use Phil\TenancyBundle\Application\TenantContext;

/**
 * Builds the roots of the site at work, as an application with several sites does.
 */
final readonly class SiteRoots implements ContentRootFactory
{
    public function __construct(
        private TenantContext $sites,
    ) {
    }

    #[Override]
    public function create(string $resourceKey): ContentRoot
    {
        $site = $this->sites->current()?->value;

        return match ($resourceKey) {
            'site_page' => new SitePage($site),
            'site_home' => new SiteHome($site),
            default => new SharedPage(),
        };
    }
}
