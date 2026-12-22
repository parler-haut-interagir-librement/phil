<?php

declare(strict_types=1);

namespace Phil\Lti\Service;

use JsonException;
use Phil\Lti\Contract\ServiceClient;
use Phil\Lti\Exception\InvalidRequest;
use Phil\Lti\Exception\ServiceFailed;
use Phil\Lti\Http\ServiceRequest;
use Phil\Lti\Http\ServiceResponse;
use Phil\Lti\Registration\PlatformRegistration;
use Phil\Url\ShownAddress;
use Phil\Url\Url;

/**
 * A call of the tool to a service of a platform with an access token of the scope it needs, its JSON read. The token
 * goes to the origins of the addresses the launch gave and of the token endpoint that issued it, and to no other: the
 * address of a next page or of a line item comes from an answer, which may name any host.
 *
 * @internal
 */
final readonly class ServiceCall
{
    public const int MAX_DEPTH = 32;

    public function __construct(
        private ServiceClient $client,
        private AccessTokenProvider $tokens,
    ) {
    }

    /**
     * @param list<string>                 $scopes
     * @param list<Url|null>               $granted the addresses the claim of the launch gives for the service
     * @param array<array-key, mixed>|null $body
     *
     * @throws InvalidRequest when the address is on none of these origins; no token is asked for
     * @throws ServiceFailed
     */
    public function send(PlatformRegistration $platform, array $scopes, string $method, Url $url, array $granted, string $accept, ?array $body = null, ?string $contentType = null): ServiceResponse
    {
        $origins = array_map(static fn (?Url $address): ?string => $address?->origin(), [$platform->tokenUrl, ...$granted]);

        if (!\in_array($url->origin(), $origins, true)) {
            throw InvalidRequest::because(\sprintf('The access token of the platform is not sent to "%s", an origin the launch does not give.', ShownAddress::of($url->toString())));
        }

        $headers = ['Authorization' => 'Bearer '.$this->tokens->token($platform, $scopes), 'Accept' => $accept];

        if (null !== $contentType) {
            $headers['Content-Type'] = $contentType;
        }

        $response = $this->client->send(new ServiceRequest($method, $url, $headers, null === $body ? null : json_encode($body, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE)));

        if (!$response->isSuccessful()) {
            throw ServiceFailed::because(\sprintf('The service at "%s" answered %d.', ShownAddress::of($url->toString()), $response->status), status: $response->status);
        }

        return $response;
    }

    /**
     * @return array<array-key, mixed>
     */
    public static function json(ServiceResponse $response): array
    {
        try {
            $value = json_decode($response->body, true, self::MAX_DEPTH, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw ServiceFailed::because('The service answered something that is not JSON.', $jsonException);
        }

        return \is_array($value) ? $value : throw ServiceFailed::because('The service answered JSON that is neither an object nor a list.');
    }
}
