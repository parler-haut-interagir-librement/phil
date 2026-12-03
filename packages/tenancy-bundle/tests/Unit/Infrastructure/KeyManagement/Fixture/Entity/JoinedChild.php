<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\KeyManagement\Fixture\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * A child of a joined hierarchy: the encrypted column it inherits stays in the table of the root.
 */
#[ORM\Entity]
#[ORM\Table(name: 'joined_child')]
class JoinedChild extends JoinedRoot
{
    #[ORM\Column(length: 255)]
    public string $extra = '';
}
