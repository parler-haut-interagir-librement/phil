<?php

declare(strict_types=1);

namespace Phil\ContactSync;

use InvalidArgumentException;
use SensitiveParameter;

/**
 * How the client signs in to the address book: a user name and an application password over HTTP Basic, or a bearer
 * token. The secret never shows in a dump nor in a message.
 */
final readonly class Credentials
{
    /**
     * @param array{string, string}|string $secret
     */
    private function __construct(
        private string $option,
        #[SensitiveParameter]
        private array|string $secret,
    ) {
    }

    public static function basic(string $user, #[SensitiveParameter] string $password): self
    {
        if ('' === $user || str_contains($user, ':') || '' === $password) {
            throw new InvalidArgumentException('HTTP Basic takes a user name without a colon, and a password.');
        }

        return new self('auth_basic', [$user, $password]);
    }

    public static function bearer(#[SensitiveParameter] string $token): self
    {
        if (1 !== preg_match('/^[A-Za-z0-9\-._~+\/]+=*$/D', $token)) {
            throw new InvalidArgumentException('A bearer token is made of the characters RFC 6750 allows.');
        }

        return new self('auth_bearer', $token);
    }

    /**
     * The options of Symfony's HTTP client that sign a request.
     *
     * @return array<string, array{string, string}|string>
     */
    public function options(): array
    {
        return [$this->option => $this->secret];
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['scheme' => $this->option];
    }
}
