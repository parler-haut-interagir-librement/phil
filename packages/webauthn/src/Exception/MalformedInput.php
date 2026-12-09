<?php

declare(strict_types=1);

namespace Phil\Webauthn\Exception;

use RuntimeException;

/**
 * Bytes that cannot be read as what they claim to be: base64url, CBOR, a COSE or SPKI public key, authenticator data
 * or client data. The message is for logs; a page shows a generic refusal.
 */
final class MalformedInput extends RuntimeException implements WebauthnException
{
    public static function because(string $why): self
    {
        return new self($why);
    }
}
