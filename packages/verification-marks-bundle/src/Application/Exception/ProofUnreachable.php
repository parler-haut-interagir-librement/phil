<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Application\Exception;

use RuntimeException;
use Throwable;

/**
 * The proof could not be read at all: the site did not answer, its address was refused as private, or the DNS lookup
 * failed. Nothing is known of the proof, so a mark is neither given nor revoked for it.
 */
final class ProofUnreachable extends RuntimeException implements VerificationMarksBundleExceptionInterface
{
    public static function site(string $address, ?Throwable $previous = null): self
    {
        return new self(\sprintf('The address "%s" could not be read.', $address), previous: $previous);
    }

    public static function dns(string $name): self
    {
        return new self(\sprintf('The TXT records of "%s" could not be read.', $name));
    }

    public static function domain(string $domain): self
    {
        return new self(\sprintf('Neither the TXT records nor the file of "%s" could be read.', $domain));
    }
}
