<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits\Exception;

use InvalidArgumentException;

/**
 * A value out of its bounds: a member, a target, a text, a summary, a reason, a list of changes or a limit.
 */
final class InvalidSuggestion extends InvalidArgumentException implements SuggestedEditsExceptionInterface
{
    public static function because(string $why): self
    {
        return new self(ucfirst($why).'.');
    }
}
