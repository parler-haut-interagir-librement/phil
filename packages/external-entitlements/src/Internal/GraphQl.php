<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Internal;

use Phil\ExternalEntitlements\Exception\InvalidPayload;
use Phil\ExternalEntitlements\Exception\SourceUnavailable;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * One GraphQL query posted to a platform: no redirect followed, so the credentials stay with the endpoint, and a
 * bounded wait.
 *
 * @internal
 */
final readonly class GraphQl
{
    /**
     * @param array<string, string> $headers the platform's credentials
     */
    public function __construct(
        private HttpClientInterface $client,
        private string $endpoint,
        private array $headers,
        private float $timeout,
        private string $source,
        private string $platform,
    ) {
    }

    /**
     * The `data` of the answer.
     *
     * @param array<string, mixed> $variables
     *
     * @return array<array-key, mixed>
     *
     * @throws SourceUnavailable when the platform cannot be reached, answers other than 200 or reports an error
     * @throws InvalidPayload    when the answer is not a GraphQL document
     */
    public function query(string $query, array $variables): array
    {
        try {
            $response = $this->client->request('POST', $this->endpoint, [
                'headers' => $this->headers,
                'json' => ['query' => $query, 'variables' => $variables],
                'max_redirects' => 0,
                'timeout' => $this->timeout,
            ]);
            $status = $response->getStatusCode();

            if (200 !== $status) {
                throw SourceUnavailable::because($this->source, \sprintf('%s answered %d', $this->platform, $status));
            }

            $document = Json::object($response->getContent());
        } catch (TransportExceptionInterface $transportException) {
            throw SourceUnavailable::because($this->source, $transportException->getMessage());
        }

        // A GraphQL error may come with partial data: a listing with a hole would end the entitlements of those missing.
        if (isset($document['errors'])) {
            throw SourceUnavailable::because($this->source, \sprintf('%s answered with errors', $this->platform));
        }

        $data = $document['data'] ?? null;

        if (!\is_array($data)) {
            throw InvalidPayload::at('data', 'not an object');
        }

        return $data;
    }
}
