<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Functional\App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Override;
use Phil\ContentBundle\Domain\Content\AbstractContentRoot;

#[ORM\Entity]
#[ORM\Table(name: 'test_procedure')]
class Procedure extends AbstractContentRoot
{
    #[ORM\Id]
    #[ORM\Column(name: 'id')]
    private ProcedureId $id;

    public function __construct(?ProcedureId $id = null)
    {
        $this->id = $id ?? ProcedureId::generate();
    }

    #[Override]
    public static function dimensionContentClass(): string
    {
        return ProcedureDimension::class;
    }

    public function id(): ProcedureId
    {
        return $this->id;
    }
}
