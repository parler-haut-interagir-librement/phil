<?php

declare(strict_types=1);

namespace Phil\UserSecretsBundle\Application\Exception;

use LogicException;
use Phil\UserSecretsBundle\Domain\Exception\UserSecretsException;

/**
 * An OAuth token due for a refresh inside a transaction of the caller. The service was not called: rolled back, the row
 * would hold a refresh token the service has already consumed, which a strict one answers by revoking the whole consent.
 */
final class RefreshInTransaction extends LogicException implements UserSecretsException
{
    public static function named(string $name): self
    {
        return new self(\sprintf('The OAuth token "%s" is due for a refresh, which a rollback of the current transaction would lose: call accessToken() before the transaction begins.', $name));
    }
}
