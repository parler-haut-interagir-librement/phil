<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Publishing;

use Phil\ActivitypubBundle\Application\Contract\PageNotes;
use Phil\ActivitypubBundle\Application\LocalActor;
use Phil\ActivitypubBundle\Domain\NoteType;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Note;
use Psr\Clock\ClockInterface;

/**
 * Announces a page by its address alone: Mastodon then shows the card the page describes.
 */
final readonly class LinkPageNotes implements PageNotes
{
    public function __construct(
        private ClockInterface $clock,
    ) {
    }

    public function noteOf(LocalActor $author, Address $id, Address $page, string $locale, string $ownerId): Note
    {
        $address = htmlspecialchars($page->value, \ENT_QUOTES);

        return new Note(
            $id,
            $author->actor->id,
            NoteType::Note,
            \sprintf('<p><a href="%1$s">%1$s</a></p>', $address),
            $this->clock->now(),
            url: $page,
            cc: [$author->actor->followers->value],
            locale: $locale,
        );
    }
}
