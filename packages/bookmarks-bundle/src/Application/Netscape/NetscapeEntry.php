<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Application\Netscape;

use DateTimeImmutable;

/**
 * One link of a bookmark file, as the file gives it: its address and title, the note under it on as many lines as it
 * has, the path of the folders it sits in, the date it was added, whether the file marks it private, and its tags.
 */
final readonly class NetscapeEntry
{
    /**
     * @param list<string> $folders the folders from the top of the file down to the link's own; none at the top
     * @param ?bool        $private the `PRIVATE` attribute; null when the file says nothing
     * @param list<string> $tags
     */
    public function __construct(
        public string $url,
        public string $title,
        public string $note = '',
        public array $folders = [],
        public ?DateTimeImmutable $addedAt = null,
        public ?bool $private = null,
        public array $tags = [],
    ) {
    }
}
