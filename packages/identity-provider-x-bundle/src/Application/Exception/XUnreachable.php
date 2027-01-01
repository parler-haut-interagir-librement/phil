<?php

declare(strict_types=1);

namespace Phil\IdentityProviderXBundle\Application\Exception;

use RuntimeException;

/**
 * X could not be read, or refused the call. The message never holds a code, a token or the person's data.
 */
final class XUnreachable extends RuntimeException
{
}
