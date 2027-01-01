<?php

declare(strict_types=1);

namespace Phil\IdentityProviderDiscordBundle\Application\Exception;

use RuntimeException;

/**
 * Discord could not be read, or refused the call. The message never holds a code, a token or the person's data.
 */
final class DiscordUnreachable extends RuntimeException
{
}
