<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Application\Exception;

use RuntimeException;

/**
 * The signed-in user has an identifier no member can have, such as an email address.
 */
final class MemberNotIdentified extends RuntimeException implements ReputationBundleExceptionInterface
{
    public static function byTheToken(): self
    {
        return new self('The user identifier of the security token cannot name a member: a member is a stable identifier, never an email address. Name a CurrentMemberInterface service in phil_reputation.pages.current_member.');
    }
}
