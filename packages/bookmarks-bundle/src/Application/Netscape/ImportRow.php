<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Application\Netscape;

use Phil\BookmarksBundle\Domain\ValueObject\Target;

/**
 * One link of a file as the import treats it: the entry read, what the import does with it, its target, and the label,
 * note and list it gets. Every bookmark is private, whatever the file says: the template shows it, and says so when
 * the file marked the link public.
 */
final readonly class ImportRow
{
    public function __construct(
        public NetscapeEntry $entry,
        public ImportStatus $status,
        public ?Target $target,
        public string $label,
        public string $note,
        public ?string $list,
        public bool $noteCut = false,
    ) {
    }

    /** Whether the file marked the link public: it is kept private here all the same. */
    public function fileSaysPublic(): bool
    {
        return false === $this->entry->private;
    }
}
