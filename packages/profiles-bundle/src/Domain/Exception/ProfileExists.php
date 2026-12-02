<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Domain\Exception;

use RuntimeException;

/**
 * The member already has a profile: a member has one.
 */
final class ProfileExists extends RuntimeException implements ProfilesExceptionInterface
{
    public static function of(string $member): self
    {
        return new self(\sprintf('The member "%s" already has a profile.', mb_scrub(mb_substr($member, 0, 80))));
    }
}
