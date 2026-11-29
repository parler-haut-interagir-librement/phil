<?php

declare(strict_types=1);

namespace Phil\WatchedWords;

/**
 * What a site does when a watched word appears in a text. The values fit a database column.
 */
enum Action: string
{
    /** The text is refused: its author sees why and changes it. */
    case Block = 'block';

    /** The text waits for a moderator's approval before anyone else sees it. */
    case Hold = 'hold';

    /** The text is published and reported to the moderators. */
    case Flag = 'flag';

    /** The words are masked, one mask per character. */
    case Censor = 'censor';

    /** The words give way to the entry's replacement text. */
    case Replace = 'replace';

    /** The words become a link to the entry's address. */
    case Link = 'link';

    /** The text receives the entry's tag. */
    case Tag = 'tag';

    /**
     * Whether an entry of this action carries an argument: a replacement, an address or a tag.
     */
    public function takesArgument(): bool
    {
        return match ($this) {
            self::Replace, self::Link, self::Tag => true,
            self::Block, self::Hold, self::Flag, self::Censor => false,
        };
    }

    /**
     * Whether the action changes the words of the text.
     */
    public function rewrites(): bool
    {
        return match ($this) {
            self::Censor, self::Replace, self::Link => true,
            self::Block, self::Hold, self::Flag, self::Tag => false,
        };
    }
}
