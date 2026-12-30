<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Functional\Mapping\App\src\Billing\Domain\Model;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
final class Invoice
{
    #[ORM\Id]
    #[ORM\Column]
    public int $id = 0;
}
