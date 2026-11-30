<?php

declare(strict_types=1);

namespace Phil\CommerceSyndicationBundle\Infrastructure\Http;

use Override;
use Phil\CommerceSyndicationBundle\Application\Port\MessageTransport;
use Phil\SafeHttp\AddressGuard;
use Phil\SafeHttp\Exception\SafeHttpException;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\SafeHttpClient;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The transport over Symfony's HTTP client, through phil/safe-http: a `POST` to the https address of a public host name
 * only — an IP address, or a host that is or resolves to a loopback, private, link-local or reserved address, is
 * refused —, no redirect followed, ten seconds at most. An address refused, a redirect, or no answer is status `0`.
 */
final readonly class HttpClientTransport implements MessageTransport, ResetInterface
{
    public function __construct(
        private SafeHttpClient $client,
    ) {
    }

    /**
     * The limits of a delivery: ten seconds of silence and in all, no redirect, a body of the size an inbox takes.
     */
    public static function limits(string $userAgent = 'PhilCommerceSyndication/0.1'): Limits
    {
        return new Limits(timeout: 10.0, maxDuration: 10.0, maxBytes: SyndicationWebhookController::MAX_BYTES, maxRedirects: 0, userAgent: $userAgent);
    }

    #[Override]
    public function send(string $url, array $headers, string $body): int
    {
        try {
            $address = AddressGuard::address($url);

            return 'https' === $address->scheme ? $this->client->send('POST', $address, $headers, $body)->status : 0;
        } catch (SafeHttpException) {
            return 0;
        }
    }

    /**
     * Forgets the addresses the client resolved, between the messages of a worker.
     */
    #[Override]
    public function reset(): void
    {
        $this->client->reset();
    }
}
