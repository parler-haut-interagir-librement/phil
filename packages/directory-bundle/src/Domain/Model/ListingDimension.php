<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Domain\Model;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;
use Phil\ContentBundle\Domain\Capability\BodyCapable;
use Phil\ContentBundle\Domain\Capability\BodyTrait;
use Phil\ContentBundle\Domain\Capability\ExcerptCapable;
use Phil\ContentBundle\Domain\Capability\ExcerptTrait;
use Phil\ContentBundle\Domain\Capability\RoutableCapable;
use Phil\ContentBundle\Domain\Capability\RoutableTrait;
use Phil\ContentBundle\Domain\Capability\SeoCapable;
use Phil\ContentBundle\Domain\Capability\SeoTrait;
use Phil\ContentBundle\Domain\Capability\WorkflowCapable;
use Phil\ContentBundle\Domain\Capability\WorkflowTrait;
use Phil\ContentBundle\Domain\Content\AbstractDimensionContent;
use Phil\DirectoryBundle\Domain\Capability\AddressCapable;
use Phil\DirectoryBundle\Domain\Capability\AddressTrait;
use Phil\DirectoryBundle\Domain\Capability\ContactCapable;
use Phil\DirectoryBundle\Domain\Capability\ContactTrait;
use Phil\DirectoryBundle\Domain\Capability\EditedByCapable;
use Phil\DirectoryBundle\Domain\Capability\EditedByTrait;
use Phil\DirectoryBundle\Domain\Capability\GenreDataCapable;
use Phil\DirectoryBundle\Domain\Capability\GenreDataTrait;
use Phil\DirectoryBundle\Domain\Capability\LocationCapable;
use Phil\DirectoryBundle\Domain\Capability\LocationTrait;
use Phil\DirectoryBundle\Domain\Capability\RelatedCapable;
use Phil\DirectoryBundle\Domain\Capability\RelatedTrait;
use Phil\DirectoryBundle\Domain\ValueObject\Words;

/**
 * A row of a listing, in a stage, a version and maybe a locale: its name and summary (the excerpt), its slug, its
 * description (the body), its SEO, how to reach it, its address and its place on a map, the listings it is related to,
 * what its genre adds, who wrote the version, and why an administrator refused it.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_directory_listing_dimension')]
final class ListingDimension extends AbstractDimensionContent implements WorkflowCapable, SeoCapable, ExcerptCapable, RoutableCapable, BodyCapable, ContactCapable, AddressCapable, LocationCapable, RelatedCapable, GenreDataCapable, EditedByCapable
{
    use AddressTrait;
    use BodyTrait;
    use ContactTrait;
    use EditedByTrait;
    use ExcerptTrait;
    use GenreDataTrait;
    use LocationTrait;
    use RelatedTrait;
    use RoutableTrait;
    use SeoTrait;
    use WorkflowTrait;

    #[ORM\Column(name: 'refusal_reason', type: 'text', nullable: true)]
    private ?string $refusalReason = null;

    #[ORM\Column(name: 'refused_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $refusedAt = null;

    /**
     * Keeps why an administrator does not publish this draft, until it changes.
     */
    public function refuse(Words $reason, DateTimeImmutable $now): void
    {
        $this->refusalReason = $reason->text;
        $this->refusedAt = $now->setTimezone(new DateTimeZone('UTC'));
    }

    public function forgetRefusal(): void
    {
        $this->refusalReason = null;
        $this->refusedAt = null;
    }

    public function refusalReason(): ?string
    {
        return $this->refusalReason;
    }

    public function refusedAt(): ?DateTimeImmutable
    {
        return $this->refusedAt;
    }
}
