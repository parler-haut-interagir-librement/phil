<?php

declare(strict_types=1);

namespace Phil\IdentityProviderMicrosoftBundle\Application;

use Phil\IdentityProviderBundle\Application\Exception\Refused;
use Phil\IdentityProviderBundle\Application\ExternalIdentity;
use Phil\IdentityProviderMicrosoftBundle\Application\Contract\SigningKeyIssuers;
use Phil\Url\Exception\InvalidUrl;
use Phil\Url\Url;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\Oidc\OidcClientInterface;
use Symfony\Component\Security\Http\Authenticator\Oidc\OidcIdToken;
use Symfony\Component\Security\Http\Authenticator\Oidc\OidcSignatureVerifier;
use Symfony\Component\Security\Http\Oidc\OidcDiscovery;

/**
 * Sign-in with Microsoft by the authorization code flow, on the OpenID Connect pieces of Symfony Security: its discovery
 * of Microsoft's endpoints, its client for the token endpoint, its verification of the ID token's signature against
 * Microsoft's keys, cached, and its check of the claims.
 *
 * `start()` gives the address of Microsoft's authorization endpoint with a state, a nonce and a PKCE challenge (S256),
 * the attempt kept in the session. `finish()` takes the attempt of the state Microsoft gives back, exchanges the code with
 * the verifier, checks the ID token — signature, tenant, issuer, audience, times, `azp`, nonce, and the issuer
 * of the key — and maps its claims. The tokens
 * Microsoft answers with are read and dropped: none is kept, and no refresh token is asked for.
 *
 * Every refusal is `external.failed`; its cause goes to the log, without the token or the person's data.
 */
final readonly class MicrosoftSignIn
{
    public function __construct(
        private OidcDiscovery $discovery,
        private OidcClientInterface $client,
        private OidcSignatureVerifier $signatures,
        private SigningKeyIssuers $keys,
        private OidcIdToken $idTokens,
        private MicrosoftSettings $settings,
        private MicrosoftClaims $claims,
        private SignInAttempts $attempts,
        private ClockInterface $clock,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * The address that sends the person to Microsoft, which will send them back to the callback, and the state of the
     * sign-in.
     *
     * @throws AuthenticationException when Microsoft's discovery document cannot be read or announces no secure endpoint
     */
    public function start(SessionInterface $session, string $callbackUrl): MicrosoftRedirect
    {
        $endpoint = $this->discovery->getSecureEndpoint('authorization_endpoint');
        $state = $this->random();
        $nonce = $this->random();
        $verifier = $this->random();

        $parameters = [
            'response_type' => 'code',
            'client_id' => $this->settings->clientId,
            'redirect_uri' => $callbackUrl,
            'scope' => MicrosoftSettings::SCOPE,
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $this->challenge($verifier),
            'code_challenge_method' => 'S256',
            'response_mode' => 'query',
            'prompt' => $this->settings->prompt,
        ];

        try {
            $url = Url::fromString($endpoint);
        } catch (InvalidUrl $invalidUrl) {
            throw new AuthenticationException('Microsoft announces an authorization endpoint that is not an address.', $invalidUrl->getCode(), previous: $invalidUrl);
        }

        $this->attempts->save($session, $state, new SignInAttempt($nonce, $verifier, $callbackUrl, $this->clock->now()->getTimestamp()));

        return new MicrosoftRedirect($url->toString().(null === $url->query ? '?' : '&').http_build_query($parameters, '', '&', \PHP_QUERY_RFC3986), $state);
    }

    /**
     * The identity Microsoft vouches for, read from the parameters of the callback.
     *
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
            throw $this->refuse('Microsoft answered with an error');
        }

        $code = $parameters['code'] ?? null;

        if (!\is_string($code) || '' === $code) {
            throw $this->refuse('the answer has no code');
        }

        try {
            $tokens = $this->client->exchangeCode($code, $attempt->redirectUri, $attempt->codeVerifier);
            $idToken = $tokens['id_token'] ?? null;

            if (!\is_string($idToken) || '' === $idToken) {
                throw new AuthenticationException('The token endpoint answered without an ID token.');
            }

            $claims = $this->signatures->verify($idToken);
            $tenant = $claims['tid'] ?? null;

            if (!\is_string($tenant) || !$this->settings->accepts($tenant)) {
                throw new AuthenticationException('The account belongs to a tenant that is not accepted.');
            }

            // The tenant ties the token to its issuer, and the issuer to the key that signed it: one key set serves
            // every tenant, and some of its keys sign for one tenant only.
            $issuer = MicrosoftSettings::issuerOf($tenant);
            $this->idTokens->validateClaims($claims, $issuer, $this->settings->clientId, $attempt->nonce);

            if (!$this->keys->signs($idToken, $tenant)) {
                throw new AuthenticationException('The key that signed the ID token is not one of its issuer.');
            }
        } catch (AuthenticationException $authenticationException) {
            throw $this->refuse($authenticationException->getMessage());
        }

        return $this->claims->identity($claims);
    }

    private function refuse(string $cause): Refused
    {
        $this->logger?->info('A sign-in with Microsoft was refused: {cause}.', ['cause' => $cause]);

        return Refused::because('external.failed');
    }

    /**
     * 256 bits, base64url-encoded to 43 characters: a state, a nonce or a PKCE verifier (RFC 7636, 4.1).
     */
    private function random(): string
    {
        return sodium_bin2base64(random_bytes(32), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    private function challenge(string $verifier): string
    {
        return sodium_bin2base64(hash('sha256', $verifier, true), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }
}
