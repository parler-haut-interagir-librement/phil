<?php

declare(strict_types=1);

namespace Phil\IdentityProviderDiscordBundle\Application;

use Phil\IdentityProviderBundle\Application\Exception\Refused;
use Phil\IdentityProviderBundle\Application\ExternalIdentity;
use Phil\IdentityProviderDiscordBundle\Application\Contract\DiscordApi;
use Phil\IdentityProviderDiscordBundle\Application\Exception\DiscordUnreachable;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * Sign-in with Discord by the OAuth 2.0 authorization code flow (https://docs.discord.com/developers/topics/oauth2).
 *
 * `start()` gives the address of Discord's authorization page with a state and a PKCE challenge (S256), the attempt kept
 * in the session. `finish()` takes the attempt of the state Discord gives back, exchanges the code with the verifier over a
 * connection of the server's own, and reads the person's profile with the token, which is dropped at once.
 *
 * Every refusal is `external.failed`; its cause goes to the log, without a token or the person's data.
 */
final readonly class DiscordSignIn
{
    public function __construct(
        private DiscordApi $api,
        private DiscordSettings $settings,
        private DiscordProfile $profile,
        private SignInAttempts $attempts,
        private ClockInterface $clock,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function start(SessionInterface $session, string $callbackUrl): DiscordRedirect
    {
        $state = $this->random();
        $verifier = $this->random();
        $this->attempts->save($session, $state, new SignInAttempt($verifier, $callbackUrl, $this->clock->now()->getTimestamp()));

        return new DiscordRedirect(DiscordSettings::AUTHORIZATION_ENDPOINT.'?'.http_build_query([
            'response_type' => 'code',
            'client_id' => $this->settings->clientId,
            'redirect_uri' => $callbackUrl,
            'scope' => DiscordSettings::SCOPE,
            'state' => $state,
            'code_challenge' => sodium_bin2base64(hash('sha256', $verifier, true), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING),
            'code_challenge_method' => 'S256',
        ], '', '&', \PHP_QUERY_RFC3986), $state);
    }

    /**
     * @param array<array-key, mixed> $parameters the query of the callback
     *
     * @throws Refused when the answer does not hold
     */
    public function finish(SessionInterface $session, array $parameters): ExternalIdentity
    {
        $state = $parameters['state'] ?? null;
        $attempt = \is_string($state) && '' !== $state ? $this->attempts->take($session, $state) : null;

        if (!$attempt instanceof SignInAttempt) {
            throw $this->refuse('no sign-in waits for this state');
        }

        if ($attempt->startedAt + $this->settings->attemptLifetime < $this->clock->now()->getTimestamp()) {
            throw $this->refuse('the sign-in waited too long');
        }

        // Discord's metadata promise the parameter: an answer without it is another provider's, or a forged one.
        if (DiscordSettings::ISSUER !== ($parameters['iss'] ?? null)) {
            throw $this->refuse('the answer does not come from Discord');
        }

        if (\array_key_exists('error', $parameters)) {
            throw $this->refuse('Discord answered with an error');
        }

        $code = $parameters['code'] ?? null;

        if (!\is_string($code) || '' === $code) {
            throw $this->refuse('the answer has no code');
        }

        try {
            return $this->profile->identity($this->api->profile($this->api->exchange($code, $attempt->redirectUri, $attempt->codeVerifier)));
        } catch (DiscordUnreachable $discordUnreachable) {
            throw $this->refuse($discordUnreachable->getMessage());
        }
    }

    private function refuse(string $cause): Refused
    {
        $this->logger?->info('A sign-in with Discord was refused: {cause}.', ['cause' => $cause]);

        return Refused::because('external.failed');
    }

    /**
     * 256 bits, base64url-encoded to 43 characters: a state or a PKCE verifier (RFC 7636, 4.1).
     */
    private function random(): string
    {
        return sodium_bin2base64(random_bytes(32), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }
}
