<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Functional\App\Tenants\Entity;

use Doctrine\ORM\Mapping as ORM;
use Override;
use Phil\ContentBundle\Domain\Content\AbstractContentRoot;

/**
 * A page every site shares: resource key `shared_page`.
 */
#[ORM\Entity]
#[ORM\Table(name: 'test_shared_page')]
class SharedPage extends AbstractContentRoot
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id')]
    protected ?int $id = null;

    #[Override]
    public static function dimensionContentClass(): string
    {
        return SharedPageDimension::class;
    }

    public function id(): ?int
    {
        return $this->id;
    }
}
