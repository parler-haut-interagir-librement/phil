<?php

declare(strict_types=1);

namespace Phil\Webauthn\Exception;

use RuntimeException;

/**
 * A response that was read but does not hold: another ceremony, challenge, origin or relying party, a user neither
 * present nor verified, a signature that does not verify, a counter that went back. The message is for logs; a page
 * shows a generic refusal.
 */
final class VerificationFailed extends RuntimeException implements WebauthnException
{
    public static function because(string $why): self
    {
        return new self($why);
    }
}
