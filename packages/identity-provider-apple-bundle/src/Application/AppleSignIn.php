<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Application;

use Phil\IdentityProviderAppleBundle\Application\Exception\InvalidAppleToken;
use Phil\IdentityProviderAppleBundle\Application\Exception\KeysUnavailable;
use Phil\IdentityProviderAppleBundle\Application\Exception\TeamKeyUnusable;
use Phil\IdentityProviderBundle\Application\Exception\Refused;
use Phil\IdentityProviderBundle\Application\ExternalIdentity;
use Phil\Url\Exception\InvalidUrl;
use Phil\Url\Url;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\Oidc\OidcClientInterface;
use Symfony\Component\Security\Http\Authenticator\Oidc\OidcIdToken;
use Symfony\Component\Security\Http\Oidc\OidcDiscovery;

/**
 * Sign in with Apple by the authorization code flow, on the OpenID Connect pieces of Symfony Security: its discovery of
 * Apple's endpoints, its client for the token endpoint — authenticated by a client secret the team signs —, and its
 * check of the claims; the signature of the ID token is checked against Apple's keys by `AppleTokenVerifier`.
 *
 * `start()` gives the address of Apple's authorization endpoint with a state and a nonce, and the answer by `POST`
 * (`form_post`), which Apple requires once a scope is asked for. The attempt is kept in a pool under the SHA-256 of the
 * state, bound to the browser by a cookie of its own whose SHA-256 the attempt keeps. No PKCE challenge is sent: Apple
 * documents none for the web, and its discovery document announces no `code_challenge_methods_supported`. `finish()`
 * takes the attempt of the state Apple posts back, checks the cookie, exchanges the code, checks the ID token —
 * signature, issuer, audience, times, `azp`, nonce — and maps its claims. The tokens Apple answers with are read and
 * dropped: none is kept.
 *
 * Every refusal is `external.failed`; its cause goes to the log, without the token or the person's data.
 */
final readonly class AppleSignIn
{
    /** A browser cookie value: 256 bits, base64url-encoded to 43 characters. */
    private const string BROWSER = '/^[A-Za-z0-9_-]{43}$/D';

    public function __construct(
        private OidcDiscovery $discovery,
        private OidcClientInterface $client,
        private AppleTokenVerifier $verifier,
        private OidcIdToken $idTokens,
        private AppleSettings $settings,
        private AppleClaims $claims,
        private SignInAttempts $attempts,
        private ClockInterface $clock,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * The address that sends the person to Apple, which will post them back to the callback, and the browser cookie
     * the answer must come back with — the one the browser already holds, when it is well formed, so that two tabs may
     * sign in at once.
     *
     * @throws AuthenticationException when Apple's discovery document cannot be read or announces no secure endpoint,
     *                                 or the attempt cannot be kept
     */
    public function start(?string $browser, string $callbackUrl): AppleRedirect
    {
        $endpoint = $this->discovery->getSecureEndpoint('authorization_endpoint');

        try {
            $url = Url::fromString($endpoint);
        } catch (InvalidUrl $invalidUrl) {
            throw new AuthenticationException('Apple announces an authorization endpoint that is not an address.', $invalidUrl->getCode(), previous: $invalidUrl);
        }

        $browser = null !== $browser && 1 === preg_match(self::BROWSER, $browser) ? $browser : $this->random();
        $state = $this->random();
        $nonce = $this->random();

        if (!$this->attempts->save($state, new SignInAttempt($nonce, $callbackUrl, $this->clock->now()->getTimestamp(), hash('sha256', $browser)))) {
            throw new AuthenticationException('The sign-in attempt could not be kept.');
        }

        $parameters = [
            'response_type' => 'code',
            'response_mode' => 'form_post',
            'client_id' => $this->settings->servicesId,
            'redirect_uri' => $callbackUrl,
            'scope' => $this->settings->scope(),
            'state' => $state,
            'nonce' => $nonce,
        ];

        return new AppleRedirect($url->toString().(null === $url->query ? '?' : '&').http_build_query($parameters, '', '&', \PHP_QUERY_RFC3986), $browser, $state);
    }

    /**
     * The identity Apple vouches for, read from the fields it posts back to the callback.
     *
     * @param ?string                 $browser    the browser cookie the answer came with
     * @param array<array-key, mixed> $parameters the fields of the callback's body
     *
     * @throws Refused when the answer does not hold
     */
    public function finish(?string $browser, array $parameters): ExternalIdentity
    {
        $state = $parameters['state'] ?? null;
        $attempt = \is_string($state) && '' !== $state ? $this->attempts->take($state) : null;

        if (!$attempt instanceof SignInAttempt) {
            throw $this->refuse('no sign-in waits for this state');
        }

        if ($attempt->startedAt + $this->settings->attemptLifetime < $this->clock->now()->getTimestamp()) {
            throw $this->refuse('the sign-in waited too long');
        }

        if (null === $browser || !hash_equals($attempt->browser, hash('sha256', $browser))) {
            throw $this->refuse('the answer came back to another browser');
        }

        if (\array_key_exists('error', $parameters)) {
            throw $this->refuse('Apple answered with an error');
        }

        $code = $parameters['code'] ?? null;

        if (!\is_string($code) || '' === $code) {
            throw $this->refuse('the answer has no code');
        }

        try {
            $tokens = $this->client->exchangeCode($code, $attempt->redirectUri);
            $idToken = $tokens['id_token'] ?? null;

            if (!\is_string($idToken) || '' === $idToken) {
                throw new AuthenticationException('The token endpoint answered without an ID token.');
            }

            $claims = $this->verifier->verify($idToken);
            $this->idTokens->validateClaims($claims, AppleSettings::ISSUER, $this->settings->servicesId, $attempt->nonce);
        } catch (AuthenticationException|InvalidAppleToken|KeysUnavailable|TeamKeyUnusable $exception) {
            throw $this->refuse($exception->getMessage());
        }

        return $this->claims->identity($claims, $parameters['user'] ?? null);
    }

    private function refuse(string $cause): Refused
    {
        $this->logger?->info('A sign-in with Apple was refused: {cause}.', ['cause' => $cause]);

        return Refused::because('external.failed');
    }

    /**
     * 256 bits, base64url-encoded to 43 characters: a state, a nonce or a browser cookie.
     */
    private function random(): string
    {
        return sodium_bin2base64(random_bytes(32), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }
}
