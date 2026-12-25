<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\Doctrine\Fixture\Switching;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Gift extends Purchase
{
}
