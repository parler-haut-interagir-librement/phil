<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Infrastructure\Testing\Fixture\Entity;

use Doctrine\ORM\Mapping as ORM;
use Phil\PrivacyBundle\Domain\Attribute\PersonalData;

/**
 * The parent of a joined inheritance: its personal column is in its own table, for every child.
 */
#[ORM\Entity]
#[ORM\Table(name: 'party')]
#[ORM\InheritanceType('JOINED')]
#[ORM\DiscriminatorColumn(name: 'kind', type: 'string')]
#[ORM\DiscriminatorMap(['guest' => Guest::class])]
abstract class Party
{
    #[ORM\Id]
    #[ORM\Column]
    public int $id = 0;

    #[ORM\Column(name: 'full_name')]
    #[PersonalData('person_name')]
    public string $name = '';
}
