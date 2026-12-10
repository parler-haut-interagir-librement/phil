<?php

declare(strict_types=1);

namespace Phil\SearchConsole\Auth;

use Override;
use Phil\SearchConsole\Contract\AccessTokenProviderInterface;
use Phil\SearchConsole\Exception\InvalidCredentials;
use SensitiveParameter;

/**
 * An access token the application got by its own means, given as it is: for a short task, or tests.
 */
final readonly class StaticAccessToken implements AccessTokenProviderInterface
{
    public function __construct(
        #[SensitiveParameter]
        private string $token,
    ) {
        if (!GoogleTokens::isToken($token)) {
            throw new InvalidCredentials('An access token is 1 to 4,096 visible ASCII characters.');
        }
    }

    #[Override]
    public function accessToken(): string
    {
        return $this->token;
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['token' => '(hidden)'];
    }
}
