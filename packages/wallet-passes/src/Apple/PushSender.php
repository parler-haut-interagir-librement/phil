<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Apple;

use Phil\SafeHttp\Exception\SafeHttpException;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\ReadRule;
use Phil\SafeHttp\SafeHttpClient;
use Phil\WalletPasses\Exception\SigningFailed;
use Phil\WalletPasses\Internal\Json;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\CurlHttpClient;

/**
 * Tells a phone, through Apple's push service, that one of its passes changed: the phone then asks `UpdateService` for
 * it. The notification is empty: Apple learns nothing of the pass.
 */
final readonly class PushSender
{
    /** Passes have no test environment: production only. */
    private const string ENDPOINT = 'https://api.push.apple.com/3/device/';

    /**
     * @param SafeHttpClient $client             one whose connections carry the certificate of the pass type;
     *                                           `withIdentity()` makes it
     * @param string         $passTypeIdentifier the topic of the notifications
     */
    public function __construct(
        private SafeHttpClient $client,
        private string $passTypeIdentifier,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * A sender that opens its connections with the certificate that signs the passes. Certificate and key are given to
     * curl from memory: no file holds them.
     *
     * @throws SigningFailed when the certificate cannot be prepared
     */
    public static function withIdentity(SigningIdentity $identity, LoggerInterface $logger = new NullLogger()): self
    {
        return new self(new SafeHttpClient(self::connection($identity), self::limits()), $identity->passTypeIdentifier, $logger);
    }

    /**
     * What a notification may cost.
     */
    public static function limits(): Limits
    {
        return new Limits(timeout: 10.0, maxDuration: 20.0, maxBytes: 65_536, maxRedirects: 0, userAgent: 'PhilWalletPasses/0.1');
    }

    /**
     * The client whose connections carry the certificate.
     *
     * @internal
     *
     * @throws SigningFailed when the certificate cannot be prepared
     */
    public static function connection(SigningIdentity $identity): CurlHttpClient
    {
        $credentials = $identity->connectionCredentials();

        return new CurlHttpClient([
            'http_version' => '2.0',
            'extra' => ['curl' => [\CURLOPT_SSLCERT_BLOB => $credentials['certificate'], \CURLOPT_SSLKEY_BLOB => $credentials['key']]],
        ]);
    }

    public static function isPushToken(string $token): bool
    {
        return 1 === preg_match('/^[0-9A-Fa-f]{2,255}$/D', $token);
    }

    public function send(string $pushToken): PushOutcome
    {
        if (!self::isPushToken($pushToken)) {
            return PushOutcome::Gone;
        }

        try {
            $response = $this->client->send('POST', self::ENDPOINT.$pushToken, ['apns-topic' => $this->passTypeIdentifier, 'Content-Type' => 'application/json'], '{}', new ReadRule('application/json'));
        } catch (SafeHttpException) {
            // Its message names the address, and the address holds the push token: it is not logged.
            $this->logger->warning("Apple's push service did not answer.");

            return PushOutcome::Retry;
        }

        $reason = Json::text($response->body, ['reason']);
        $outcome = match (true) {
            200 === $response->status => PushOutcome::Accepted,
            410 === $response->status, 400 === $response->status && 'BadDeviceToken' === $reason => PushOutcome::Gone,
            429 === $response->status, $response->status >= 500 => PushOutcome::Retry,
            default => PushOutcome::Refused,
        };

        if (PushOutcome::Refused === $outcome) {
            $this->logger->error("Apple's push service refused a notification: status {status}, {reason}.", ['status' => $response->status, 'reason' => $reason ?? 'no reason']);
        }

        return $outcome;
    }
}
