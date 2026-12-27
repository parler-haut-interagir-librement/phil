<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain;

/**
 * The two generations of HTTP signatures the Fediverse speaks.
 */
enum SignatureVersion: string
{
    /** RFC 9421, HTTP Message Signatures. */
    case Rfc9421 = 'rfc9421';

    /** draft-cavage-http-signatures-12, which most servers still send. */
    case Cavage = 'draft-cavage';

    public function other(): self
    {
        return self::Rfc9421 === $this ? self::Cavage : self::Rfc9421;
    }
}
