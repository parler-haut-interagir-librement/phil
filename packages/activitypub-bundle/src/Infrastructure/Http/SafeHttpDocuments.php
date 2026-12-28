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
use Phil\SafeHttp\SafeResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Reads the JSON documents of other servers through phil/safe-http, signed when a FetchSigner is given.
 */
final readonly class SafeHttpDocuments
{
    public const string ACTIVITY_STREAMS = 'https://www.w3.org/ns/activitystreams';

    public const string ACCEPT = 'application/activity+json, application/ld+json; profile="'.self::ACTIVITY_STREAMS.'"';

    private const string JSON_LD = 'application/ld+json';

    public function __construct(
        private SafeHttpClient $client,
        private ?FetchSigner $signer = null,
        private ?LocalhostHttp $localhost = null,
    ) {
    }

    /**
     * Reads a document that its server vouches for: served as ActivityStreams, and by the origin asked. A file that a
     * stranger uploaded there comes as plain JSON, and an open redirect leads elsewhere: neither speaks for the server.
     *
     * @return array<array-key, mixed>
     *
     * @throws RemoteUnreachable when the server does not answer with a whole ActivityStreams document of its own
     * @throws InvalidDocument   when the document is not a JSON object
     */
    public function readActivity(Address $address): array
    {
        return $this->document($address, self::ACCEPT, ['application/activity+json', self::JSON_LD], true, true);
    }

    /**
     * Reads a document that a redirect may leave to another server, as WebFinger allows.
     *
     * @param list<string> $types the media types read
     *
     * @return array<array-key, mixed>
     *
     * @throws RemoteUnreachable when the server does not answer with a whole document
     * @throws InvalidDocument   when the document is not a JSON object
     */
    public function read(Address $address, string $accept, array $types, bool $signed = true): array
    {
        return $this->document($address, $accept, $types, $signed, false);
    }

    /**
     * @param list<string> $types
     *
     * @return array<array-key, mixed>
     */
    private function document(Address $address, string $accept, array $types, bool $signed, bool $vouched): array
    {
        $url = Address::of($address->document());
        $body = null;
        $get = function (array $headers) use ($url, $accept, $types, $vouched, &$body): int {
            ['status' => $status, 'body' => $body] = $this->get($url, $headers, $accept, $types, $vouched);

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
    private function get(Address $url, array $headers, string $accept, array $types, bool $vouched): array
    {
        // The client writes the Host of the address itself, the one that was signed, and refuses to be given it.
        unset($headers['Host']);

        if ($this->localhost instanceof LocalhostHttp && $url->isLocalhost()) {
            ['status' => $status, 'body' => $body, 'type' => $type] = $this->localhost->request('GET', $url, [...$headers, 'Accept' => $accept]);

            return ['status' => $status, 'body' => !$vouched || $this->isActivityStreams($type) ? $body : null];
        }

        try {
            $response = $this->client->send('GET', $url->value, $headers, rule: new ReadRule($accept, $types));
        } catch (SafeHttpException $safeHttpException) {
            throw RemoteUnreachable::at($url->value, $safeHttpException);
        }

        if ($vouched && Address::of($response->url->toString())->origin() !== $url->origin()) {
            throw RemoteUnreachable::redirected($url->value, $response->url->host);
        }

        return ['status' => $response->status, 'body' => $response->complete && (!$vouched || $this->isActivityStreams($response->header('content-type'))) ? $response->body : null];
    }

    private function isActivityStreams(?string $contentType): bool
    {
        $type = SafeResponse::mediaTypeOf($contentType);

        if (self::JSON_LD !== $type) {
            return 'application/activity+json' === $type;
        }

        $profile = HeaderUtils::combine(HeaderUtils::split((string) $contentType, ';='))['profile'] ?? '';

        // A profile is a list of addresses separated by spaces (RFC 6906).
        return \is_string($profile) && \in_array(self::ACTIVITY_STREAMS, explode(' ', $profile), true);
    }
}
