<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Application;

use Override;
use Phil\IdentityProviderAppleBundle\Application\Contract\TeamKeyInterface;
use Phil\IdentityProviderAppleBundle\Application\Exception\TeamKeyUnusable;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Http\OAuth2\ClientAuthentication\ClientAuthenticationInterface;

/**
 * How the application authenticates at Apple's token endpoint: Apple's client secret is a JWT the team signs ES256 —
 * `iss` the team, `sub` the Services ID, `aud` Apple —, sent as `client_secret` in the body (`client_secret_post`).
 * It is made again on each request and is valid five minutes, so that no long-lived secret exists anywhere.
 */
final readonly class ClientSecret implements ClientAuthenticationInterface
{
    /** The seconds a client secret is valid; Apple accepts up to six months. */
    public const int LIFETIME = 300;

    public function __construct(
        private AppleSettings $settings,
        private TeamKeyInterface $key,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     *
     * @throws TeamKeyUnusable when the team's key cannot sign
     */
    #[Override]
    public function authenticate(string $clientId, string $tokenEndpoint, array $options): array
    {
        $body = \is_array($options['body'] ?? null) ? $options['body'] : [];
        $body['client_secret'] = $this->secret();
        $options['body'] = $body;

        return $options;
    }

    #[Override]
    public function getMethod(): string
    {
        return 'client_secret_post';
    }

    /**
     * A client secret signed now.
     *
     * @throws TeamKeyUnusable when the team's key cannot sign
     */
    public function secret(): string
    {
        $now = $this->clock->now()->getTimestamp();
        $input = $this->encode(json_encode(['alg' => 'ES256', 'kid' => $this->settings->keyId], \JSON_THROW_ON_ERROR))
            .'.'.$this->encode(json_encode([
                'iss' => $this->settings->teamId,
                'iat' => $now,
                'exp' => $now + self::LIFETIME,
                'aud' => AppleSettings::ISSUER,
                'sub' => $this->settings->servicesId,
            ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES));
        $signature = $this->key->sign($input);

        if (64 !== \strlen($signature)) {
            throw TeamKeyUnusable::signature();
        }

        return $input.'.'.$this->encode($signature);
    }

    private function encode(string $bytes): string
    {
        return sodium_bin2base64($bytes, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }
}
