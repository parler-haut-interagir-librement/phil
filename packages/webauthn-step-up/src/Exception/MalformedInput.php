<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Exception;

use RuntimeException;

/**
 * Bytes that cannot be read as what they claim to be: base64url, CBOR, a COSE or SPKI public key, authenticator data,
 * client data, or the JSON of a browser's answer. `StepUp` turns it into `Refused`; it reaches the application only
 * from the readers it calls itself, such as `PublicKey::fromCose()`.
 */
final class MalformedInput extends RuntimeException implements StepUpException
{
    public static function because(string $why): self
    {
        return new self($why);
    }
}
