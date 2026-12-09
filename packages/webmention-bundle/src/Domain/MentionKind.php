<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Domain;

/**
 * What the source page does with the target, read from the microformats2 properties of its h-entry that link to the
 * target: `u-in-reply-to`, `u-like-of`, `u-repost-of`, `u-bookmark-of`; a plain mention otherwise.
 */
enum MentionKind: string
{
    case Mention = 'mention';
    case Reply = 'reply';
    case Like = 'like';
    case Repost = 'repost';
    case Bookmark = 'bookmark';

    /**
     * The kind of the microformats2 class of a link, null for another class.
     */
    public static function ofClass(string $class): ?self
    {
        return match ($class) {
            'u-in-reply-to' => self::Reply,
            'u-like-of' => self::Like,
            'u-repost-of' => self::Repost,
            'u-bookmark-of' => self::Bookmark,
            default => null,
        };
    }
}
