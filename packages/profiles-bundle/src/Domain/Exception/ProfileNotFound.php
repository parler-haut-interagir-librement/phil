<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Domain\Exception;

use RuntimeException;

/**
 * The member has no profile.
 */
final class ProfileNotFound extends RuntimeException implements ProfilesExceptionInterface
{
    public static function of(string $member): self
    {
        return new self(\sprintf('The member "%s" has no profile.', mb_scrub(mb_substr($member, 0, 80))));
    }
}
