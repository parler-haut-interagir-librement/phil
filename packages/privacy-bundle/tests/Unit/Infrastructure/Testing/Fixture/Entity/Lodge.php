<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Infrastructure\Testing\Fixture\Entity;

use Doctrine\ORM\Mapping as ORM;
use Phil\PrivacyBundle\Domain\Attribute\PersonalData;

/**
 * An entity whose first personal property is not mapped and whose second is: only the second is a personal column.
 */
#[ORM\Entity]
#[ORM\Table(name: 'lodge')]
final class Lodge
{
    #[ORM\Id]
    #[ORM\Column]
    public int $id = 0;

    #[PersonalData('person_name')]
    public string $owner = '';

    #[ORM\Column]
    #[PersonalData('person_name')]
    public string $manager = '';
}
