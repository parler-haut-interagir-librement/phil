<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\Doctrine\Fixture\Switching;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Phil\TenancyBundle\Domain\Attribute\TenantScoped;

/**
 * An entity of one tenant, at the root of a hierarchy, that cascades to its notes.
 */
#[ORM\Entity]
#[ORM\Table(name: 'purchase')]
#[ORM\InheritanceType('SINGLE_TABLE')]
#[ORM\DiscriminatorColumn(name: 'kind')]
#[ORM\DiscriminatorMap(['purchase' => self::class, 'gift' => Gift::class])]
#[TenantScoped(field: 'tenantRef')]
class Purchase
{
    /** @var Collection<array-key, Note> */
    #[ORM\OneToMany(targetEntity: Note::class, mappedBy: 'purchase', cascade: ['all'])]
    public Collection $notes;

    #[ORM\ManyToOne(cascade: ['detach'])]
    public ?Note $cover = null;

    #[ORM\ManyToOne]
    public ?Note $aside = null;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column]
        public string $id,
        #[ORM\Column]
        public string $tenantRef,
        #[ORM\ManyToOne(inversedBy: 'purchases')]
        public ?Member $member = null,
    ) {
        $this->notes = new ArrayCollection();
    }
}
