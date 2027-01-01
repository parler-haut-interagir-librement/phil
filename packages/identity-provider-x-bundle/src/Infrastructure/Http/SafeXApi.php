<?php

declare(strict_types=1);

namespace Phil\IdentityProviderXBundle\Infrastructure\Http;

use JsonException;
use Override;
use Phil\IdentityProviderXBundle\Application\Contract\XApi;
use Phil\IdentityProviderXBundle\Application\Exception\XUnreachable;
use Phil\IdentityProviderXBundle\Application\XSettings;
use Phil\SafeHttp\Exception\SafeHttpException;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\ReadRule;
use Phil\SafeHttp\SafeHttpClient;
use SensitiveParameter;
use Symfony\Contracts\Service\ResetInterface;

/**
 * X read through `phil/safe-http`: private networks refused, no redirect followed, the time and the bytes bounded.
 */
final readonly class SafeXApi implements XApi, ResetInterface
{
    public function __construct(
        private SafeHttpClient $client,
        private string $clientId,
        #[SensitiveParameter]
        private string $clientSecret,
    ) {
    }

    /**
     * 5 seconds of silence, 10 in all, 64 KiB, no redirect.
     */
    public static function limits(): Limits
    {
        return new Limits(timeout: 5.0, maxDuration: 10.0, maxBytes: 65_536, maxRedirects: 0, userAgent: 'PhilIdentityProviderX/0.1');
    }

    #[Override]
    public function exchange(#[SensitiveParameter] string $code, string $redirectUri, #[SensitiveParameter] string $codeVerifier): string
    {
        $answer = $this->read('POST', XSettings::TOKEN_ENDPOINT, [
            'Authorization' => 'Basic '.sodium_bin2base64(rawurlencode($this->clientId).':'.rawurlencode($this->clientSecret), \SODIUM_BASE64_VARIANT_ORIGINAL),
            'Content-Type' => 'application/x-www-form-urlencoded',
        ], http_build_query([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $codeVerifier,
        ], '', '&'));
        $token = $answer['access_token'] ?? null;

        // Sent back on the next call: a line break or any other control character stops here.
        return \is_string($token) && 1 === preg_match('/^[\x21-\x7e]+$/D', $token) ? $token : throw new XUnreachable('the token endpoint gave no access token');
    }

    #[Override]
    public function profile(#[SensitiveParameter] string $accessToken): array
    {
        $answer = $this->read('GET', XSettings::PROFILE_ENDPOINT, ['Authorization' => 'Bearer '.$accessToken]);
        $user = $answer['data'] ?? null;

        return \is_array($user) ? $user : throw new XUnreachable('the profile has no user');
    }

    #[Override]
    public function reset(): void
    {
        $this->client->reset();
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array<array-key, mixed>
     */
    private function read(string $method, string $url, #[SensitiveParameter] array $headers, #[SensitiveParameter] string $body = ''): array
    {
        try {
            $response = $this->client->send($method, $url, $headers, $body, new ReadRule('application/json'));
        } catch (SafeHttpException) {
            throw new XUnreachable('X could not be read');
        }

        if (200 !== $response->status) {
            throw new XUnreachable(\sprintf('X answered with the status %d', $response->status));
        }

        try {
            $answer = json_decode($response->body, true, 16, \JSON_BIGINT_AS_STRING | \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new XUnreachable('X gave an answer that is not JSON');
        }

        return \is_array($answer) ? $answer : throw new XUnreachable('X gave an answer that is not an object');
    }
}
