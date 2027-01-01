<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Functional\App\Tenants\Entity;

use Doctrine\ORM\Mapping as ORM;
use Phil\ContentBundle\Domain\Capability\BodyCapable;
use Phil\ContentBundle\Domain\Capability\BodyTrait;
use Phil\ContentBundle\Domain\Capability\RoutableCapable;
use Phil\ContentBundle\Domain\Capability\RoutableTrait;
use Phil\ContentBundle\Domain\Capability\WorkflowCapable;
use Phil\ContentBundle\Domain\Capability\WorkflowTrait;
use Phil\ContentBundle\Domain\Content\AbstractDimensionContent;

#[ORM\Entity]
#[ORM\Table(name: 'test_shared_page_dimension')]
class SharedPageDimension extends AbstractDimensionContent implements WorkflowCapable, RoutableCapable, BodyCapable
{
    use BodyTrait;
    use RoutableTrait;
    use WorkflowTrait;
}
