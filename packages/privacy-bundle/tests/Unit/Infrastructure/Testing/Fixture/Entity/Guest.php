<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Infrastructure\Testing\Fixture\Entity;

use Doctrine\ORM\Mapping as ORM;
use Phil\PrivacyBundle\Domain\Attribute\PersonalData;

#[ORM\Entity]
#[ORM\Table(name: 'guest')]
final class Guest extends Party
{
    #[ORM\Column]
    #[PersonalData('phone')]
    public string $phone = '';

    #[ORM\Column]
    public string $table = '';
}
