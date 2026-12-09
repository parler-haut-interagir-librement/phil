<?php

declare(strict_types=1);

namespace Phil\VerificationMarks\Exception;

use RuntimeException;

/**
 * The proof was looked for and not found: no `rel="me"` link back on the page, or no record or file holding the
 * challenge of the domain.
 */
final class ProofNotFound extends RuntimeException implements VerificationMarksExceptionInterface
{
    public static function linkBack(): self
    {
        return new self('The page holds no rel="me" link back to the profile.');
    }

    public static function domain(): self
    {
        return new self('Neither the TXT records nor the file served hold the challenge of the domain.');
    }
}
