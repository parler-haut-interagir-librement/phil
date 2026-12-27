<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\EditorialCalendar\PublicationBatch;
use Phil\EditorialCalendarBundle\Domain\Text;

/**
 * A batch of phil/editorial-calendar as the table keeps it. Each item names its batch, so that it has one at most.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_editorial_batch_moment', columns: ['publish_at'])]
final class EditorialBatch
{
    public const string TABLE = 'phil_editorial_batch';

    public const int MAX_ITEMS = 100;

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
    public readonly string $id;

    #[ORM\Column(name: 'title', length: Text::MAX_TITLE)]
    private string $title;

    #[ORM\Column(name: 'publish_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $publishAt;

    /** Changes with the batch, its items and their states. */
    #[ORM\Column(name: 'revision', type: 'integer')]
    private int $revision = 1;

    /** The publications that failed since the last change. */
    #[ORM\Column(name: 'attempts', type: 'integer')]
    private int $attempts = 0;

    public function __construct(string $id, string $title, ?DateTimeImmutable $publishAt)
    {
        $this->id = Text::uuid($id);
        $this->hold($title, $publishAt);
    }

    public function change(string $title, ?DateTimeImmutable $publishAt): void
    {
        $this->hold($title, $publishAt);
        $this->touch();
    }

    /**
     * Notes that its items, or the state of one of them, changed.
     */
    public function touch(): void
    {
        ++$this->revision;
        $this->attempts = 0;
    }

    /**
     * The batch of phil/editorial-calendar, with the identifiers of its items.
     *
     * @param non-empty-list<string> $items
     */
    public function of(array $items): PublicationBatch
    {
        return new PublicationBatch($this->id, $this->title, $items, $this->publishAt);
    }

    public function title(): string
    {
        return $this->title;
    }

    public function publishAt(): ?DateTimeImmutable
    {
        return $this->publishAt;
    }

    public function revision(): int
    {
        return $this->revision;
    }

    public function attempts(): int
    {
        return $this->attempts;
    }

    private function hold(string $title, ?DateTimeImmutable $publishAt): void
    {
        $this->title = Text::title($title);
        $this->publishAt = $publishAt instanceof DateTimeImmutable ? Text::utc($publishAt) : null;
    }
}
