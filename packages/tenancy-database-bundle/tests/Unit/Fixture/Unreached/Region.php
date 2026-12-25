<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Unit\Fixture\Unreached;

use Doctrine\ORM\Mapping as ORM;

/**
 * Shared reference data the tenant's rows reference, which a move leaves where it is.
 */
#[ORM\Entity]
#[ORM\Table(name: 'region')]
class Region
{
    #[ORM\Id]
    #[ORM\Column]
    public string $code = '';
}
