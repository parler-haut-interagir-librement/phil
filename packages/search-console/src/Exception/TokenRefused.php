<?php

declare(strict_types=1);

namespace Phil\SearchConsole\Exception;

use RuntimeException;

/**
 * Google's token endpoint refused to give an access token: a key revoked, a refresh token withdrawn by the person
 * (`invalid_grant`), a client unknown. Only the OAuth error code is kept: Google's description may quote the request.
 */
final class TokenRefused extends RuntimeException implements SearchConsoleException
{
    public function __construct(string $message, public readonly int $status, public readonly ?string $error)
    {
        parent::__construct($message, $status);
    }

    public static function answered(int $status, ?string $error): self
    {
        $error = null !== $error && 1 === preg_match('/^[a-z_]{1,64}$/D', $error) ? $error : null;

        return new self(\sprintf('Google refused an access token with status %d%s.', $status, null === $error ? '' : ' ('.$error.')'), $status, $error);
    }

    /**
     * Whether the grant itself is gone, a refresh token revoked or a key deleted: asking again will not help.
     */
    public function isGrantRevoked(): bool
    {
        return 'invalid_grant' === $this->error;
    }
}
