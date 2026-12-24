<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Application\Exception;

use LogicException;

/**
 * Someone is signed in under a name no member can have, such as an email address.
 */
final class MemberNotIdentified extends LogicException implements UserBlocksBundleExceptionInterface
{
    public static function byTheToken(): self
    {
        return new self('The user identifier of the security token is no member\'s, an email address perhaps: name in "phil_user_blocks.settings.current_member" the service that gives the member.');
    }
}
