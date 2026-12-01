<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Infrastructure\Testing\Fixture\Entity;

use Doctrine\ORM\Mapping as ORM;
use Phil\PrivacyBundle\Domain\Attribute\PersonalData;

/**
 * An entity whose only personal property is not mapped: it has no personal column.
 */
#[ORM\Entity]
#[ORM\Table(name: 'venue')]
final class Venue
{
    #[ORM\Id]
    #[ORM\Column]
    public int $id = 0;

    #[PersonalData('person_name')]
    public string $owner = '';
}
