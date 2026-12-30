<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Functional\Mapping\App\src\Ordering\Domain\Model;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
final class Order
{
    #[ORM\Id]
    #[ORM\Column]
    public int $id = 0;
}
