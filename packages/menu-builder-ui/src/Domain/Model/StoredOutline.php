<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Domain\Model;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;
use Phil\MenuBuilderUi\Domain\Exception\InvalidOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\MenuOutline;

/**
 * The outline saved for a menu, whole in one row: a visitor sees the menu before a save or after it, never between.
 * Without an outline, the menu went back to its default; the row stays, so that its revisions never start again.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'phil_menu_outline')]
final class StoredOutline
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'menu', length: 100)]
        private string $menu,
        #[ORM\Column(name: 'outline', type: 'text', nullable: true)]
        private ?string $outline,
        #[ORM\Column(name: 'revision')]
        private int $revision,
        #[ORM\Column(name: 'updated_at')]
        private DateTimeImmutable $updatedAt,
    ) {
    }

    public function menu(): string
    {
        return $this->menu;
    }

    /**
     * @throws InvalidOutline when another version of the package wrote it, or it was changed by hand
     */
    public function outline(): ?MenuOutline
    {
        return null === $this->outline ? null : MenuOutline::fromJson($this->outline);
    }

    /**
     * How many times the menu was saved or put back to its default.
     */
    public function revision(): int
    {
        return $this->revision;
    }

    public function updatedAt(): DateTimeImmutable
    {
        // A database that keeps no time zone gives back the time in the zone of PHP: it was written in UTC.
        return new DateTimeImmutable($this->updatedAt->format('Y-m-d H:i:s'), new DateTimeZone('UTC'));
    }
}
