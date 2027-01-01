<?php

declare(strict_types=1);

namespace Phil\IdentityProviderFacebookBundle\Infrastructure\Http;

use JsonException;
use Override;
use Phil\IdentityProviderFacebookBundle\Application\Contract\FacebookApi;
use Phil\IdentityProviderFacebookBundle\Application\Exception\FacebookUnreachable;
use Phil\IdentityProviderFacebookBundle\Application\FacebookSettings;
use Phil\SafeHttp\Exception\SafeHttpException;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\ReadRule;
use Phil\SafeHttp\SafeHttpClient;
use SensitiveParameter;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Facebook read through `phil/safe-http`: private networks refused, no redirect followed, the time and the bytes bounded.
 * The name is read only when it is asked for.
 */
final readonly class SafeFacebookApi implements FacebookApi, ResetInterface
{
    public function __construct(
        private SafeHttpClient $client,
        private string $clientId,
        #[SensitiveParameter]
        private string $clientSecret,
        private bool $requestProfile,
    ) {
    }

    /**
     * 5 seconds of silence, 10 in all, 64 KiB, no redirect.
     */
    public static function limits(): Limits
    {
        return new Limits(timeout: 5.0, maxDuration: 10.0, maxBytes: 65_536, maxRedirects: 0, userAgent: 'PhilIdentityProviderFacebook/0.1');
    }

    #[Override]
    public function exchange(#[SensitiveParameter] string $code, string $redirectUri, #[SensitiveParameter] string $codeVerifier): string
    {
        $answer = $this->read(FacebookSettings::TOKEN_ENDPOINT, [
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $codeVerifier,
        ]);
        $token = $answer['access_token'] ?? null;

        // Sent back on the next call: a line break or any other control character stops here.
        return \is_string($token) && 1 === preg_match('/^[\x21-\x7e]+$/D', $token) ? $token : throw new FacebookUnreachable('the token endpoint gave no access token');
    }

    #[Override]
    public function profile(#[SensitiveParameter] string $accessToken): array
    {
        return $this->read(FacebookSettings::PROFILE_ENDPOINT, [
            'fields' => $this->requestProfile ? 'id,name,email' : 'id,email',
            'access_token' => $accessToken,
            // Shows the call comes from the application itself: a stolen token alone is of no use once the application
            // requires the proof at Facebook.
            'appsecret_proof' => hash_hmac('sha256', $accessToken, $this->clientSecret),
        ]);
    }

    #[Override]
    public function reset(): void
    {
        $this->client->reset();
    }

    /**
     * Facebook documents both calls as a GET whose parameters hold the secret and the token: no message holds an address.
     *
     * @param array<string, string> $parameters
     *
     * @return array<array-key, mixed>
     */
    private function read(string $endpoint, #[SensitiveParameter] array $parameters): array
    {
        try {
            $response = $this->client->get($endpoint.'?'.http_build_query($parameters, '', '&', \PHP_QUERY_RFC3986), new ReadRule('application/json'));
        } catch (SafeHttpException) {
            throw new FacebookUnreachable('Facebook could not be read');
        }

        if (200 !== $response->status) {
            throw new FacebookUnreachable(\sprintf('Facebook answered with the status %d', $response->status));
        }

        try {
            $answer = json_decode($response->body, true, 16, \JSON_BIGINT_AS_STRING | \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new FacebookUnreachable('Facebook gave an answer that is not JSON');
        }

        return \is_array($answer) ? $answer : throw new FacebookUnreachable('Facebook gave an answer that is not an object');
    }
}
