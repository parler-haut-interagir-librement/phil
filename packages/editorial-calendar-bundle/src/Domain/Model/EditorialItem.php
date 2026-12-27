<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use LogicException;
use Phil\EditorialCalendar\AuthorId;
use Phil\EditorialCalendar\ItemState;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendarBundle\Domain\Text;
use Phil\Resource\ResourceReference;

/**
 * A planned item of phil/editorial-calendar as the table keeps it, with the batch it is published with. The rules are
 * those of `PlannedItem`: this entity only holds its values.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_editorial_item_moment', columns: ['publish_at', 'state'])]
#[ORM\Index(name: 'phil_editorial_item_state', columns: ['state', 'publish_at'])]
#[ORM\Index(name: 'phil_editorial_item_batch', columns: ['batch_id'])]
#[ORM\Index(name: 'phil_editorial_item_author', columns: ['author'])]
final class EditorialItem
{
    public const string TABLE = 'phil_editorial_item';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
    public readonly string $id;

    #[ORM\Column(name: 'content_kind', length: 64)]
    private string $contentKind;

    #[ORM\Column(name: 'content_id', length: 255)]
    private string $contentId;

    #[ORM\Column(name: 'title', length: Text::MAX_TITLE)]
    private string $title;

    #[ORM\Column(name: 'locale', length: Text::MAX_LANGUAGE)]
    private string $locale;

    #[ORM\Column(name: 'author', length: Text::MAX_NAME)]
    private string $author;

    #[ORM\Column(name: 'section', length: Text::MAX_NAME, nullable: true)]
    private ?string $section;

    #[ORM\Column(name: 'state', length: 16, enumType: ItemState::class)]
    private ItemState $state;

    #[ORM\Column(name: 'publish_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $publishAt;

    #[ORM\Column(name: 'batch_id', length: 36, nullable: true, options: ['fixed' => true])]
    private ?string $batch = null;

    #[ORM\Column(name: 'batch_place', type: 'integer')]
    private int $batchPlace = 0;

    /** Changes with every change, so that two people never overwrite each other. */
    #[ORM\Column(name: 'revision', type: 'integer')]
    private int $revision = 1;

    /** The publications that failed since the last change. */
    #[ORM\Column(name: 'attempts', type: 'integer')]
    private int $attempts = 0;

    public function __construct(PlannedItem $item)
    {
        $this->id = Text::uuid($item->id);
        $this->hold($item);
    }

    public function item(): PlannedItem
    {
        return PlannedItem::restore($this->id, ResourceReference::of($this->contentKind, $this->contentId), $this->title, $this->locale, new AuthorId($this->author), $this->state, $this->publishAt, $this->section);
    }

    /**
     * Takes the values of the item after a change.
     */
    public function replace(PlannedItem $item): void
    {
        if ($item->id !== $this->id) {
            throw new LogicException('An item is replaced only by itself.');
        }

        $this->hold($item);
        ++$this->revision;
        $this->attempts = 0;
    }

    public function joinBatch(string $batch, int $place): void
    {
        $this->batch = $batch;
        $this->batchPlace = $place;
        ++$this->revision;
        $this->attempts = 0;
    }

    public function leaveBatch(): void
    {
        $this->batch = null;
        $this->batchPlace = 0;
        ++$this->revision;
        $this->attempts = 0;
    }

    public function state(): ItemState
    {
        return $this->state;
    }

    public function batch(): ?string
    {
        return $this->batch;
    }

    public function batchPlace(): int
    {
        return $this->batchPlace;
    }

    public function revision(): int
    {
        return $this->revision;
    }

    public function attempts(): int
    {
        return $this->attempts;
    }

    private function hold(PlannedItem $item): void
    {
        $this->contentKind = $item->content->key;
        $this->contentId = $item->content->id;
        $this->title = $item->title;
        $this->locale = $item->locale;
        $this->author = $item->author->value;
        $this->section = $item->section;
        $this->state = $item->state;
        $this->publishAt = $item->publishAt instanceof DateTimeImmutable ? Text::utc($item->publishAt) : null;
    }
}
