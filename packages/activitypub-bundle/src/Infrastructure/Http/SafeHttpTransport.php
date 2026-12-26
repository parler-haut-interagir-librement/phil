<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Http;

use Phil\ActivitypubBundle\Application\Contract\Transport;
use Phil\ActivitypubBundle\Domain\Exception\RemoteUnreachable;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\SafeHttp\Exception\RefusedRedirect;
use Phil\SafeHttp\Exception\SafeHttpException;
use Phil\SafeHttp\SafeHttpClient;

/**
 * Posts the deliveries through phil/safe-http: the inboxes come from the documents of other servers.
 */
final readonly class SafeHttpTransport implements Transport
{
    public function __construct(
        private SafeHttpClient $client,
        private ?LocalhostHttp $localhost = null,
    ) {
    }

    public function post(Address $inbox, array $headers, string $body): int
    {
        // The client writes the Host of the address itself, the one that was signed, and refuses to be given it.
        unset($headers['Host']);

        if ($this->localhost instanceof LocalhostHttp && $inbox->isLocalhost()) {
            return $this->localhost->request('POST', $inbox, $headers, $body)['status'];
        }

        try {
            return $this->client->send('POST', $inbox->value, $headers, $body)->status;
        } catch (RefusedRedirect) {
            // The server did answer. The signature holds for this address only, so no redirect of a delivery is followed.
            return 308;
        } catch (SafeHttpException $safeHttpException) {
            throw RemoteUnreachable::at($inbox->value, $safeHttpException);
        }
    }
}
