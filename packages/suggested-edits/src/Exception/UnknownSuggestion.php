<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits\Exception;

use RuntimeException;

/**
 * No suggestion has this identifier.
 */
final class UnknownSuggestion extends RuntimeException implements SuggestedEditsExceptionInterface
{
    public static function of(string $id): self
    {
        return new self(\sprintf('No suggestion has the identifier "%s".', mb_strimwidth(mb_scrub($id, 'UTF-8'), 0, 40, '…', 'UTF-8')));
    }
}
