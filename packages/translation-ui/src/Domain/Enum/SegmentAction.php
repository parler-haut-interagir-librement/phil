<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Domain\Enum;

/**
 * What the form of a segment asks for.
 */
enum SegmentAction: string
{
    case Save = 'save';
    case Suggest = 'suggest';
    case Approve = 'approve';
    /** The stale target still holds for the new source. */
    case Confirm = 'confirm';
    /** The text is the same in both languages, on purpose. */
    case Keep = 'keep';
    case Clear = 'clear';

    /**
     * Whether the text of the form is what gets written.
     */
    public function takesText(): bool
    {
        return self::Keep !== $this && self::Clear !== $this;
    }
}
