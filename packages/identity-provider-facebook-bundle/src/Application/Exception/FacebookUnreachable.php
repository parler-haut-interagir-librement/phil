<?php

declare(strict_types=1);

namespace Phil\IdentityProviderFacebookBundle\Application\Exception;

use RuntimeException;

/**
 * Facebook could not be read, or refused the call. The message never holds a code, a token or the person's data.
 */
final class FacebookUnreachable extends RuntimeException
{
}
