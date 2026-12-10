<?php

declare(strict_types=1);

namespace Phil\SearchConsole\Auth;

use LogicException;
use Override;
use Phil\SearchConsole\Contract\TokenGrantInterface;
use Phil\SearchConsole\Exception\InvalidCredentials;
use SensitiveParameter;

/**
 * A person's consent, kept as the refresh token Google gave the application's OAuth client when the person allowed it
 * to read their Search Console (scope `webmasters.readonly`, offline access). The person may withdraw it at any time:
 * Google then answers `invalid_grant`, and the application asks again.
 *
 * The secret and the token are never shown: neither `var_dump()` nor `serialize()` gives them.
 */
final readonly class RefreshToken implements TokenGrantInterface
{
    public function __construct(
        private string $clientId,
        #[SensitiveParameter]
        private string $clientSecret,
        #[SensitiveParameter]
        private string $refreshToken,
    ) {
        foreach (['client id' => $clientId, 'client secret' => $clientSecret, 'refresh token' => $refreshToken] as $name => $value) {
            if (!GoogleTokens::isToken($value)) {
                throw new InvalidCredentials(\sprintf('The %s is 1 to 4,096 visible ASCII characters.', $name));
            }
        }
    }

    #[Override]
    public function tokenRequest(int $now): array
    {
        return ['grant_type' => 'refresh_token', 'client_id' => $this->clientId, 'client_secret' => $this->clientSecret, 'refresh_token' => $this->refreshToken];
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['clientId' => $this->clientId, 'clientSecret' => '(hidden)', 'refreshToken' => '(hidden)'];
    }

    /**
     * @return never
     */
    public function __serialize(): array
    {
        throw new LogicException("A refresh token is not serialized: store it encrypted, by the application's means.");
    }
}
