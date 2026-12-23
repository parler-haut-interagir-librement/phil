<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Application\Netscape;

use Phil\BookmarksBundle\Domain\Model\Bookmark;

/**
 * What the Netscape file of a member leaves out: the format holds addresses only, and no reminder.
 */
final readonly class ExportOmissions
{
    /**
     * @param list<Bookmark> $withoutAddress  the bookmarks left out, their target having no address, the oldest first
     * @param list<Bookmark> $withoutReminder the bookmarks in the file whose waiting reminder is not, the oldest first
     */
    public function __construct(
        public array $withoutAddress,
        public array $withoutReminder,
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->withoutAddress && [] === $this->withoutReminder;
    }
}
