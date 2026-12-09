<?php

declare(strict_types=1);

namespace Phil\VerificationMarks\Exception;

use RuntimeException;

/**
 * The member may not grant, recognize or revoke this mark: the verifier policy refused. The policy's reasons stay its
 * own.
 */
final class NotAllowed extends RuntimeException implements VerificationMarksExceptionInterface
{
    public static function for(string $member): self
    {
        return new self(\sprintf('The member "%s" may not do this.', $member));
    }
}
