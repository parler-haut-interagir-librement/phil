<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Internal;

use Phil\SafeHttp\Exception\SafeHttpException;
use Phil\SafeHttp\ReadRule;
use Phil\SafeHttp\SafeHttpClient;
use Phil\WalletPasses\Exception\ServiceRefused;
use Phil\WalletPasses\Exception\Unreachable;
use Phil\WalletPasses\Google\ServiceAccount;
use Psr\Clock\ClockInterface;

/**
 * The access tokens of the service account for the Google Wallet API, each kept in memory until a minute before it
 * expires.
 *
 * @internal
 */
final class GoogleAccessTokens
{
    private const string SCOPE = 'https://www.googleapis.com/auth/wallet_object.issuer';

    /** Seconds. */
    private const int LIFETIME = 3600;

    private const int MARGIN = 60;

    private ?string $token = null;

    private int $expiresAt = 0;

    public function __construct(
        private readonly SafeHttpClient $client,
        private readonly ServiceAccount $account,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @throws ServiceRefused when Google refuses the account
     * @throws Unreachable    when Google does not answer, or not with a token
     */
    public function token(): string
    {
        $now = $this->clock->now()->getTimestamp();

        if (null !== $this->token && $now < $this->expiresAt - self::MARGIN) {
            return $this->token;
        }

        $assertion = $this->account->sign(['iss' => $this->account->clientEmail, 'scope' => self::SCOPE, 'aud' => ServiceAccount::TOKEN_ENDPOINT, 'iat' => $now, 'exp' => $now + self::LIFETIME]);

        try {
            $response = $this->client->send('POST', ServiceAccount::TOKEN_ENDPOINT, ['Content-Type' => 'application/x-www-form-urlencoded'], http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $assertion], '', '&', \PHP_QUERY_RFC3986), new ReadRule('application/json'));
        } catch (SafeHttpException $safeHttpException) {
            throw Unreachable::because('Google did not answer the request for an access token.', $safeHttpException);
        }

        if (429 === $response->status || $response->status >= 500) {
            throw Unreachable::because(\sprintf('Google gives no access token for now: status %d.', $response->status));
        }

        if (!$response->isSuccessful()) {
            throw ServiceRefused::answered($response->status, Json::text($response->body, ['error']));
        }

        $answer = $response->complete ? json_decode($response->body, true, 8) : null;
        $token = \is_array($answer) ? $answer['access_token'] ?? null : null;
        $lifetime = \is_array($answer) ? $answer['expires_in'] ?? self::LIFETIME : null;

        if (!\is_string($token) || 1 !== preg_match('/^[\x21-\x7E]{1,4096}$/D', $token) || !\is_int($lifetime)) {
            throw Unreachable::because('Google answered the request for an access token without one.');
        }

        $this->token = $token;
        $this->expiresAt = $now + min($lifetime, self::LIFETIME);

        return $token;
    }

    /**
     * Drops the token held, after Google refused it.
     */
    public function forget(): void
    {
        $this->token = null;
    }
}
