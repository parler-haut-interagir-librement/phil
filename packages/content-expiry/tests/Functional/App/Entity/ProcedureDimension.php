<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Functional\App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Phil\ContentBundle\Domain\Capability\ExcerptCapable;
use Phil\ContentBundle\Domain\Capability\ExcerptTrait;
use Phil\ContentBundle\Domain\Capability\RoutableCapable;
use Phil\ContentBundle\Domain\Capability\RoutableTrait;
use Phil\ContentBundle\Domain\Capability\WorkflowCapable;
use Phil\ContentBundle\Domain\Capability\WorkflowTrait;
use Phil\ContentBundle\Domain\Content\AbstractDimensionContent;

/**
 * A row of a procedure, filed in a section language by language.
 */
#[ORM\Entity]
#[ORM\Table(name: 'test_procedure_dimension')]
class ProcedureDimension extends AbstractDimensionContent implements WorkflowCapable, ExcerptCapable, RoutableCapable, SectionCapable
{
    use ExcerptTrait;
    use RoutableTrait;
    use SectionTrait;
    use WorkflowTrait;
}
