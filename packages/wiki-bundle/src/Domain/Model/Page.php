<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\WikiBundle\Domain\Identifier;
use Phil\WikiBundle\Domain\Slugs;

/**
 * A page of a wiki. It keeps its identifier, wiki and creation; its title and slug change by `rename()`, its place in
 * the tree by `place()`, its latest revision by `revised()`, its protection by `protect()`. A page holds no content:
 * each revision holds the whole content of the page as it was saved.
 *
 * The tree is free: a page has a parent or none, and its depth is counted from the top of the wiki. Siblings keep the
 * order the members gave them, before or after one another; the position stored is only the rank of that order.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\UniqueConstraint(name: 'phil_wiki_page_slug', columns: ['wiki', 'slug'])]
#[ORM\Index(name: 'phil_wiki_page_children', columns: ['wiki', 'parent_id', 'position'])]
#[ORM\Index(name: 'phil_wiki_page_recent', columns: ['wiki', 'updated_at'])]
final class Page
{
    public const string TABLE = 'phil_wiki_page';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 26, options: ['fixed' => true])]
    private string $id;

    #[ORM\Column(name: 'wiki', length: Identifier::MAX_WIKI_LENGTH)]
    private string $wiki;

    #[ORM\Column(name: 'slug', length: Identifier::MAX_SLUG_LENGTH)]
    private string $slug;

    #[ORM\Column(name: 'title', length: Identifier::MAX_TITLE_LENGTH)]
    private string $title;

    #[ORM\Column(name: 'parent_id', length: 26, nullable: true, options: ['fixed' => true])]
    private ?string $parentId = null;

    #[ORM\Column(name: 'depth', type: 'smallint')]
    private int $depth = 0;

    #[ORM\Column(name: 'position', type: 'integer')]
    private int $position = 0;

    #[ORM\Column(name: 'protected', type: 'boolean')]
    private bool $protected = false;

    #[ORM\Column(name: 'latest_revision', type: 'integer')]
    private int $latestRevision = 0;

    #[ORM\Column(name: 'updated_at', type: 'datetime_utc_immutable')]
    private DateTimeImmutable $updatedAt;

    public function __construct(
        string $id,
        string $wiki,
        string $title,
        #[ORM\Column(name: 'created_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $createdAt,
    ) {
        $this->id = Identifier::id($id, 'page');
        $this->wiki = Identifier::wiki($wiki);
        $this->title = Identifier::title($title);
        $this->slug = Slugs::of($this->title);
        $this->updatedAt = $this->createdAt;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function wiki(): string
    {
        return $this->wiki;
    }

    public function slug(): string
    {
        return $this->slug;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function parentId(): ?string
    {
        return $this->parentId;
    }

    /** How far the page sits from the top of the wiki: 0 for a page without a parent. */
    public function depth(): int
    {
        return $this->depth;
    }

    /** The rank of the page among its siblings, from 0. */
    public function position(): int
    {
        return $this->position;
    }

    public function isProtected(): bool
    {
        return $this->protected;
    }

    /** The number of the latest revision; 0 before the first. */
    public function latestRevision(): int
    {
        return $this->latestRevision;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Gives the page another title, and the slug of that title.
     */
    public function rename(string $title, DateTimeImmutable $at): void
    {
        $this->title = Identifier::title($title);
        $this->slug = Slugs::of($this->title);
        $this->updatedAt = $at;
    }

    /**
     * Puts the page under a parent, or at the top, at a depth and a rank among its siblings.
     */
    public function place(?string $parentId, int $depth, int $position): void
    {
        $this->parentId = null === $parentId ? null : Identifier::id($parentId, 'page');
        $this->depth = max(0, $depth);
        $this->position = max(0, $position);
    }

    /**
     * The rank among the siblings only.
     */
    public function rank(int $position): void
    {
        $this->position = max(0, $position);
    }

    /**
     * Counts a new revision, or the latest amended.
     */
    public function revised(int $number, DateTimeImmutable $at): void
    {
        $this->latestRevision = max($this->latestRevision, $number);
        $this->updatedAt = $at;
    }

    public function protect(bool $protected): void
    {
        $this->protected = $protected;
    }
}
