<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Functional\Mapping\App\src\Legacy;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
final class Stamp
{
    #[ORM\Id]
    #[ORM\Column]
    public int $id = 0;
}
