<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\Doctrine\Fixture\Switching;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * An account every tenant shares, with collections of what each tenant holds of it.
 */
#[ORM\Entity]
#[ORM\Table(name: 'member')]
class Member
{
    /** @var Collection<int, Purchase> */
    #[ORM\OneToMany(targetEntity: Purchase::class, mappedBy: 'member', orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    public Collection $purchases;

    /** @var Collection<int, Purchase> */
    #[ORM\ManyToMany(targetEntity: Purchase::class, fetch: 'EXTRA_LAZY')]
    #[ORM\JoinTable(name: 'member_favourite')]
    #[ORM\OrderBy(['id' => 'ASC'])]
    public Collection $favourites;

    /** @var Collection<int, Note> */
    #[ORM\OneToMany(targetEntity: Note::class, mappedBy: 'member', cascade: ['persist'])]
    public Collection $notes;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column]
        public string $id,
        #[ORM\Column]
        public string $name = '',
    ) {
        $this->purchases = new ArrayCollection();
        $this->favourites = new ArrayCollection();
        $this->notes = new ArrayCollection();
    }
}
