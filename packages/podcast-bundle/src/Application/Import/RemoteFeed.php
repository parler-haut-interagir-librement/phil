<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application\Import;

use Phil\PodcastBundle\Domain\ValueObject\ShowDetails;

/**
 * The feed of a podcast on another host, read and not yet imported.
 */
final readonly class RemoteFeed
{
    /**
     * @param string            $address the one it was read at
     * @param string|null       $guid    its `podcast:guid`, when it has a valid one
     * @param ShowDetails|null  $details null when the feed lacks what a podcast needs: a title, a description, a language,
     *                                   a cover and a category of Apple Podcasts
     * @param bool              $locked  whether its host tells the other platforms not to import it
     * @param list<RemoteItem>  $items
     * @param list<SkippedItem> $skipped
     * @param string|null       $next    the address of the page of the feed that follows, when it has several
     */
    public function __construct(
        public string $address,
        public ?string $guid,
        public ?ShowDetails $details,
        public bool $locked,
        public array $items,
        public array $skipped,
        public ?string $next = null,
    ) {
    }

    /**
     * This feed, with the episodes of its following page.
     */
    public function followedBy(self $page): self
    {
        return new self($this->address, $this->guid, $this->details, $this->locked, [...$this->items, ...$page->items], [...$this->skipped, ...$page->skipped], $page->next);
    }
}
