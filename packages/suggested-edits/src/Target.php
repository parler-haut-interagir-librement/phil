<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits;

use Phil\SuggestedEdits\Exception\InvalidSuggestion;

/**
 * What a suggestion changes: a subject of the application — `answer:42`, `wiki/page/7`, the pattern of
 * `phil/reputation` — and, when it targets one block of a UJO document rather than the whole content, that block's
 * identifier.
 *
 * A subject is 1 to 191 letters, digits, `.`, `_`, `:`, `/` or `-`, starting with a letter or a digit; a block is 1 to
 * 64 letters, digits, `_` or `-`. The library never reads the document: the application passes the block's text.
 */
final readonly class Target
{
    public const int MAX_SUBJECT_LENGTH = 191;

    public const int MAX_BLOCK_LENGTH = 64;

    /**
     * @throws InvalidSuggestion when the subject or the block is out of its bounds
     */
    public function __construct(
        public string $subject,
        public ?string $block = null,
    ) {
        if (1 !== preg_match('#^[A-Za-z0-9][A-Za-z0-9._:/-]{0,190}$#D', $subject)) {
            throw InvalidSuggestion::because(\sprintf('a subject is 1 to %d letters, digits, ".", "_", ":", "/" or "-", starting with a letter or a digit', self::MAX_SUBJECT_LENGTH));
        }

        if (null !== $block && 1 !== preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $block)) {
            throw InvalidSuggestion::because(\sprintf('a block is 1 to %d letters, digits, "_" or "-"', self::MAX_BLOCK_LENGTH));
        }
    }

    /**
     * @throws InvalidSuggestion when the subject or the block is out of its bounds
     */
    public static function of(string $subject, ?string $block = null): self
    {
        return new self($subject, $block);
    }

    /**
     * Whether both name the same content, or the same block of it.
     */
    public function equals(self $other): bool
    {
        return $this->subject === $other->subject && $this->block === $other->block;
    }

    /**
     * The subject, followed by `#` and the block when there is one: one string to index the target by.
     */
    public function key(): string
    {
        return null === $this->block ? $this->subject : $this->subject.'#'.$this->block;
    }
}
