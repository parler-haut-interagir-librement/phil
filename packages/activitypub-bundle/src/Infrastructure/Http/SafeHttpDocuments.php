<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Http;

use Phil\ActivitypubBundle\Application\Signature\FetchSigner;
use Phil\ActivitypubBundle\Domain\Exception\InvalidDocument;
use Phil\ActivitypubBundle\Domain\Exception\RemoteUnreachable;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Document;
use Phil\SafeHttp\Exception\SafeHttpException;
use Phil\SafeHttp\ReadRule;
use Phil\SafeHttp\SafeHttpClient;

/**
 * Reads the JSON documents of other servers through phil/safe-http, signed when a FetchSigner is given.
 */
final readonly class SafeHttpDocuments
{
    public function __construct(
        private SafeHttpClient $client,
        private ?FetchSigner $signer = null,
        private ?LocalhostHttp $localhost = null,
    ) {
    }

    /**
     * @param list<string> $types the media types read
     *
     * @return array<array-key, mixed>
     *
     * @throws RemoteUnreachable when the server does not answer with a whole document
     * @throws InvalidDocument   when the document is not a JSON object
     */
    public function read(Address $address, string $accept, array $types, bool $signed = true): array
    {
        $url = Address::of($address->document());
        $body = null;
        $get = function (array $headers) use ($url, $accept, $types, &$body): int {
            ['status' => $status, 'body' => $body] = $this->get($url, $headers, $accept, $types);

            return $status;
        };
        $status = $signed && $this->signer instanceof FetchSigner ? $this->signer->get($url, $get) : $get([]);

        if (200 !== $status || null === $body) {
            throw RemoteUnreachable::status($url->value, $status);
        }

        return Document::decode($body);
    }

    /**
     * @param array<string, string> $headers
     * @param list<string>          $types
     *
     * @return array{status: int, body: ?string} the body is null when it was cut, or is of a type not read
     */
    private function get(Address $url, array $headers, string $accept, array $types): array
    {
        // The client writes the Host of the address itself, the one that was signed, and refuses to be given it.
        unset($headers['Host']);

        if ($this->localhost instanceof LocalhostHttp && $url->isLocalhost()) {
            return $this->localhost->request('GET', $url, [...$headers, 'Accept' => $accept]);
        }

        try {
            $response = $this->client->send('GET', $url->value, $headers, rule: new ReadRule($accept, $types));
        } catch (SafeHttpException $safeHttpException) {
            throw RemoteUnreachable::at($url->value, $safeHttpException);
        }

        return ['status' => $response->status, 'body' => $response->complete ? $response->body : null];
    }
}
