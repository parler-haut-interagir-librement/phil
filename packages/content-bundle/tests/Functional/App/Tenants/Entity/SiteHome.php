<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Functional\App\Tenants\Entity;

use Doctrine\ORM\Mapping as ORM;
use Override;
use Phil\ContentBundle\Domain\Content\AbstractContentRoot;
use Phil\TenancyBundle\Domain\Attribute\TenantScoped;

/**
 * The only home page of each site: resource key `site_home`.
 */
#[ORM\Entity]
#[ORM\Table(name: 'test_site_home')]
#[TenantScoped('site')]
class SiteHome extends AbstractContentRoot
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id')]
    protected ?int $id = null;

    public function __construct(
        #[ORM\Column(name: 'site', length: 255, nullable: true)]
        private ?string $site = null,
    ) {
    }

    #[Override]
    public static function dimensionContentClass(): string
    {
        return SiteHomeDimension::class;
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function site(): ?string
    {
        return $this->site;
    }
}
