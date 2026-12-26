<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Application\Contract;

/**
 * Whom the owner of a list means by the name they type to share its curation: without it, they type an identifier.
 */
interface MemberFinderInterface
{
    /** The most characters the pages hand over. */
    public const int MAX_LENGTH = 191;

    /**
     * The identifier of the member the name designates, or null when there is none, or the viewer may not know of them:
     * the page answers both the same way.
     *
     * @param string $name   a user name, as typed: trimmed, valid UTF-8, 1 to `MAX_LENGTH` characters
     * @param string $viewer the owner of the list
     */
    public function find(string $name, string $viewer): ?string;
}
