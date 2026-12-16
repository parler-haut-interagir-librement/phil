<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Application\Exception;

use RuntimeException;

/**
 * Another request gave the subject the same standing mark first: of two requests that confirm the same site or grant the
 * same statement at once, the second is refused by the table's unique index rather than giving a second mark.
 */
final class StandingMarkExists extends RuntimeException implements VerificationMarksBundleExceptionInterface
{
    public static function for(string $subject, string $kind): self
    {
        return new self(\sprintf('The subject "%s" already holds that standing mark of the kind "%s".', $subject, $kind));
    }
}
