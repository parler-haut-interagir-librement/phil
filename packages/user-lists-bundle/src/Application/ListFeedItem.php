<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Application;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * What a member of the list published: its author, its address, its title and an excerpt, both plain text.
 */
final readonly class ListFeedItem
{
    public string $url;

    /**
     * @throws InvalidArgumentException when the title is empty, or the address is no path of the site nor an http(s) one
     */
    public function __construct(
        public string $author,
        string $url,
        public string $title,
        public DateTimeImmutable $publishedAt,
        public string $summary = '',
    ) {
        if ('' === trim($title)) {
            throw new InvalidArgumentException('The title of an item is the text of its link: it is not empty.');
        }

        $this->url = Link::check($url);
    }
}
