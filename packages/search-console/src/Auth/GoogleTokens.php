<?php

declare(strict_types=1);

namespace Phil\SearchConsole\Auth;

use Override;
use Phil\SafeHttp\Exception\SafeHttpException;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\ReadRule;
use Phil\SafeHttp\SafeHttpClient;
use Phil\SearchConsole\Answer;
use Phil\SearchConsole\Contract\AccessTokenProviderInterface;
use Phil\SearchConsole\Contract\TokenGrantInterface;
use Phil\SearchConsole\Exception\TokenRefused;
use Phil\SearchConsole\Exception\Unreachable;
use Phil\SearchConsole\Exception\UnreadableAnswer;
use Psr\Clock\ClockInterface;

/**
 * Access tokens from Google's token endpoint, for a grant — a service account or a person's refresh token — kept until
 * a minute before they expire, then asked for again. The request goes through phil/safe-http to Google's endpoint
 * only, its answer read to 64 KiB.
 *
 * One instance holds one token: a worker keeps it between messages, and `forget()` drops it, after a 401 say.
 */
final class GoogleTokens implements AccessTokenProviderInterface
{
    public const string ENDPOINT = 'https://oauth2.googleapis.com/token';

    /** The only scope asked for: reading Search Console, never changing it. */
    public const string SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';

    /** A token is asked for again this many seconds before it expires. */
    private const int MARGIN = 60;

    private ?string $token = null;

    private int $expiresAt = 0;

    public function __construct(
        private readonly SafeHttpClient $client,
        private readonly TokenGrantInterface $grant,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * The limits of a token request: a short answer, quickly.
     */
    public static function limits(): Limits
    {
        return new Limits(timeout: 10.0, maxDuration: 20.0, maxBytes: 65_536, maxRedirects: 0, userAgent: 'PhilSearchConsole/0.1');
    }

    /**
     * Whether a text may be a token or a secret: visible ASCII, which a header holds as it is.
     */
    public static function isToken(string $text): bool
    {
        return 1 === preg_match('/^[\x21-\x7E]{1,4096}$/D', $text);
    }

    /**
     * @throws TokenRefused     when Google refuses the grant
     * @throws Unreachable      when Google does not answer
     * @throws UnreadableAnswer when its answer holds no token
     */
    #[Override]
    public function accessToken(): string
    {
        $now = $this->now();

        if (null !== $this->token && $now < $this->expiresAt - self::MARGIN) {
            return $this->token;
        }

        try {
            $response = $this->client->send('POST', self::ENDPOINT, ['Content-Type' => 'application/x-www-form-urlencoded'], http_build_query($this->grant->tokenRequest($now), '', '&', \PHP_QUERY_RFC3986), new ReadRule('application/json'));
        } catch (SafeHttpException $safeHttpException) {
            throw Unreachable::because(self::ENDPOINT, $safeHttpException);
        }

        if (!$response->isSuccessful()) {
            $error = null;

            try {
                $error = Answer::decode(self::ENDPOINT, $response->body)->fields['error'] ?? null;
            } catch (UnreadableAnswer) {
                // The refusal below is thrown with its status alone.
            }

            throw TokenRefused::answered($response->status, \is_string($error) ? $error : null);
        }

        if (!$response->complete) {
            throw UnreadableAnswer::at(self::ENDPOINT, 'it is longer than the limits');
        }

        $answer = Answer::decode(self::ENDPOINT, $response->body);
        $token = $answer->string('access_token');

        if (!self::isToken($token)) {
            throw UnreadableAnswer::at(self::ENDPOINT, '"access_token" is not a token');
        }

        $lifetime = $answer->optionalCount('expires_in') ?? 3600;
        $this->token = $token;
        $this->expiresAt = $now + min($lifetime, 86_400);

        return $token;
    }

    /**
     * Drops the token held: the next request asks for another.
     */
    public function forget(): void
    {
        $this->token = null;
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }
}
