<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Domain\Exception;

use RuntimeException;

/**
 * A change of a segment that was not made, with the translation key of what to tell the person.
 */
final class SegmentRefused extends RuntimeException implements TranslationUiException
{
    public function __construct(string $message, public readonly string $translationKey, public readonly bool $isConflict = false)
    {
        parent::__construct($message);
    }

    public static function gone(string $document, string $key): self
    {
        return new self(\sprintf('Document "%s" has no segment "%s".', $document, $key), 'error.gone', true);
    }

    /**
     * The source or the target is no longer the one the person was looking at.
     */
    public static function changed(): self
    {
        return new self('The segment changed since it was shown.', 'error.changed', true);
    }

    public static function notReviewer(): self
    {
        return new self('Reviewing is not allowed here.', 'error.not_reviewer');
    }

    public static function emptyTarget(): self
    {
        return new self('A translation holds at least a word.', 'error.empty');
    }

    public static function unusableTarget(): self
    {
        return new self('The translation is too long or is not valid text.', 'error.unusable');
    }

    public static function nothingToApprove(): self
    {
        return new self('Only a translation written for the current source can be approved.', 'error.nothing_to_approve');
    }

    public static function notStale(): self
    {
        return new self('Only the translation of a source that changed is confirmed.', 'error.not_stale');
    }
}
