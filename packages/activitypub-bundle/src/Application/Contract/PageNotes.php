<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application\Contract;

use Phil\ActivitypubBundle\Application\LocalActor;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Note;

/**
 * Writes the text that announces a page, by the application: its title, a summary, its image. Without one, the bundle
 * announces the address of the page alone.
 */
interface PageNotes
{
    /**
     * @param Address $id      the address the text must take
     * @param Address $page    the canonical address of the page
     * @param string  $locale  a BCP 47 tag
     * @param string  $ownerId the page, as the package that owns it names it
     *
     * @return ?Note null to leave the page out of the Fediverse
     */
    public function noteOf(LocalActor $author, Address $id, Address $page, string $locale, string $ownerId): ?Note;
}
