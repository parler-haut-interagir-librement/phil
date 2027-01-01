<?php

declare(strict_types=1);

namespace Phil\IdentityProviderDiscordBundle\Infrastructure\Http;

use JsonException;
use Override;
use Phil\IdentityProviderDiscordBundle\Application\Contract\DiscordApi;
use Phil\IdentityProviderDiscordBundle\Application\DiscordSettings;
use Phil\IdentityProviderDiscordBundle\Application\Exception\DiscordUnreachable;
use Phil\SafeHttp\Exception\SafeHttpException;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\ReadRule;
use Phil\SafeHttp\SafeHttpClient;
use SensitiveParameter;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Discord read through `phil/safe-http`: private networks refused, no redirect followed, the time and the bytes bounded.
 */
final readonly class SafeDiscordApi implements DiscordApi, ResetInterface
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
        return new Limits(timeout: 5.0, maxDuration: 10.0, maxBytes: 65_536, maxRedirects: 0, userAgent: 'DiscordBot (https://ph-il.ca, 0.1)');
    }

    #[Override]
    public function exchange(#[SensitiveParameter] string $code, string $redirectUri, #[SensitiveParameter] string $codeVerifier): string
    {
        $answer = $this->read('POST', DiscordSettings::TOKEN_ENDPOINT, [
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
        return \is_string($token) && 1 === preg_match('/^[\x21-\x7e]+$/D', $token) ? $token : throw new DiscordUnreachable('the token endpoint gave no access token');
    }

    #[Override]
    public function profile(#[SensitiveParameter] string $accessToken): array
    {
        return $this->read('GET', DiscordSettings::PROFILE_ENDPOINT, ['Authorization' => 'Bearer '.$accessToken]);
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
            throw new DiscordUnreachable('Discord could not be read');
        }

        if (200 !== $response->status) {
            throw new DiscordUnreachable(\sprintf('Discord answered with the status %d', $response->status));
        }

        try {
            $answer = json_decode($response->body, true, 16, \JSON_BIGINT_AS_STRING | \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new DiscordUnreachable('Discord gave an answer that is not JSON');
        }

        return \is_array($answer) ? $answer : throw new DiscordUnreachable('Discord gave an answer that is not an object');
    }
}
