<?php

declare(strict_types=1);

namespace Phil\AccessibilityStatementBundle\Application\Exception;

use Phil\AccessibilityStatement\Exception\AccessibilityStatementException;
use RuntimeException;

/**
 * A review not recorded: the statement comes from the configuration, where `reviewed_at` is written by hand, or the
 * moment given is still to come.
 */
final class ReviewRefused extends RuntimeException implements AccessibilityStatementException
{
    public static function readOnly(): self
    {
        return new self('The statement comes from the configuration: its review is written there, as reviewed_at.');
    }

    public static function inTheFuture(): self
    {
        return new self('A review is recorded once it is done, not before.');
    }
}
