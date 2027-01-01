<?php

declare(strict_types=1);

namespace Phil\IdentityProviderFacebookBundle\Application;

use Phil\IdentityProviderBundle\Application\Exception\Refused;
use Phil\IdentityProviderBundle\Application\ExternalIdentity;
use Phil\IdentityProviderFacebookBundle\Application\Contract\FacebookApi;
use Phil\IdentityProviderFacebookBundle\Application\Exception\FacebookUnreachable;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * Sign-in with Facebook by the OAuth 2.0 authorization code flow (https://developers.facebook.com/docs/facebook-login/guides/advanced/oidc-token).
 *
 * `start()` gives the address of Facebook's authorization page with a state and a PKCE challenge (S256), the attempt kept
 * in the session. `finish()` takes the attempt of the state Facebook gives back, exchanges the code with the verifier over a
 * connection of the server's own, and reads the person's profile with the token, which is dropped at once.
 *
 * Every refusal is `external.failed`; its cause goes to the log, without a token or the person's data.
 */
final readonly class FacebookSignIn
{
    public function __construct(
        private FacebookApi $api,
        private FacebookSettings $settings,
        private FacebookProfile $profile,
        private SignInAttempts $attempts,
        private ClockInterface $clock,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function start(SessionInterface $session, string $callbackUrl): FacebookRedirect
    {
        $state = $this->random();
        $verifier = $this->random();
        $this->attempts->save($session, $state, new SignInAttempt($verifier, $callbackUrl, $this->clock->now()->getTimestamp()));

        return new FacebookRedirect(FacebookSettings::AUTHORIZATION_ENDPOINT.'?'.http_build_query([
            'response_type' => 'code',
            'client_id' => $this->settings->clientId,
            'redirect_uri' => $callbackUrl,
            'scope' => FacebookSettings::SCOPE,
            'state' => $state,
            // Facebook documents PKCE with the scope `openid`, which asks for a nonce: it would return in the ID token,
            // which is not read, the person coming from the profile endpoint.
            'nonce' => $this->random(),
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

        if (\array_key_exists('error', $parameters)) {
            throw $this->refuse('Facebook answered with an error');
        }

        $code = $parameters['code'] ?? null;

        if (!\is_string($code) || '' === $code) {
            throw $this->refuse('the answer has no code');
        }

        try {
            return $this->profile->identity($this->api->profile($this->api->exchange($code, $attempt->redirectUri, $attempt->codeVerifier)));
        } catch (FacebookUnreachable $facebookUnreachable) {
            throw $this->refuse($facebookUnreachable->getMessage());
        }
    }

    private function refuse(string $cause): Refused
    {
        $this->logger?->info('A sign-in with Facebook was refused: {cause}.', ['cause' => $cause]);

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
