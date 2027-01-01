<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Functional\App\Tenants\Entity;

use Doctrine\ORM\Mapping as ORM;
use Override;
use Phil\ContentBundle\Domain\Content\AbstractContentRoot;
use Phil\TenancyBundle\Domain\Attribute\TenantScoped;

/**
 * A page that belongs to one site: resource key `site_page`.
 */
#[ORM\Entity]
#[ORM\Table(name: 'test_site_page')]
#[TenantScoped('site')]
class SitePage extends AbstractContentRoot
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
        return SitePageDimension::class;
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
