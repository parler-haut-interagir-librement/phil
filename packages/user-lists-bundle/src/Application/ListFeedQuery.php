<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Application;

use Phil\UserLists\UserList;

/**
 * One page of a list's feed: who reads it, the list with its settings, its members, and where the page starts.
 */
final readonly class ListFeedQuery
{
    /** The longest cursor the page passes on. */
    public const int MAX_CURSOR_LENGTH = 255;

    /**
     * @param list<string> $members the authors to read, up to 5,000
     * @param string|null  $after   the `next` of the page before, as the reader's browser sends it: check it like any input
     */
    public function __construct(
        public ?string $viewer,
        public UserList $list,
        public array $members,
        public ?string $after,
        public int $limit,
    ) {
    }

    /**
     * Whether the page can pass this cursor on: `MAX_CURSOR_LENGTH` bytes of UTF-8 at most, without a control character.
     */
    public static function takes(string $cursor): bool
    {
        return \strlen($cursor) <= self::MAX_CURSOR_LENGTH && 1 === preg_match('/^\P{C}+$/Du', $cursor);
    }
}
