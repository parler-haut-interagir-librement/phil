<?php

declare(strict_types=1);

namespace Phil\ErrorTracking;

use Phil\ErrorTracking\Internal\Text;
use Phil\IpAnonymizer\Contract\IpAnonymizer;
use Phil\IpAnonymizer\IpAddress;
use SensitiveParameter;

/**
 * The request an event happened in, reduced: its method, its address, its route, a few headers by lower-case name and
 * the client's address as an anonymizer left it — never the body, never the raw address. Only the headers of
 * {@see self::DEFAULT_HEADERS} are kept, with those the caller names: a proxy, an access service or a script adds
 * headers of its own, which carry identities and addresses under names no list of refusals can follow. The headers
 * known to carry the client's raw address, {@see self::CLIENT_ADDRESS_HEADERS}, are dropped even when named. The
 * scrubber still filters the query, the secrets and the e-mail addresses
 * before the summary is written anywhere.
 */
final readonly class RequestSummary
{
    public const int MAX_URL_LENGTH = 2048;

    public const int MAX_HEADERS = 50;

    public const int MAX_HEADER_LENGTH = 1024;

    /**
     * The headers kept without being named.
     */
    public const array DEFAULT_HEADERS = [
        'accept', 'accept-language', 'content-length', 'content-type', 'host', 'origin', 'referer', 'user-agent',
        'x-requested-with',
    ];

    /**
     * The headers, by lower-case name, through which proxies, load balancers and content delivery networks pass on the
     * client's raw address; never kept.
     */
    public const array CLIENT_ADDRESS_HEADERS = [
        'forwarded', 'x-forwarded-for', 'x-original-forwarded-for', 'x-forwarded', 'forwarded-for', 'x-real-ip',
        'cf-connecting-ip', 'cf-connecting-ipv6', 'true-client-ip', 'x-client-ip', 'client-ip', 'x-cluster-client-ip',
        'fastly-client-ip', 'x-originating-ip', 'x-remote-ip', 'x-remote-addr', 'x-envoy-external-address',
        'fly-client-ip', 'x-azure-clientip', 'x-azure-socketip', 'do-connecting-ip', 'x-vercel-forwarded-for',
    ];

    public string $method;

    public string $url;

    public ?string $route;

    /**
     * @var array<string, string>
     */
    public array $headers;

    public ?string $clientAddress;

    /**
     * The headers kept because they were named, by lower-case name.
     *
     * @var list<string>
     */
    public array $extraHeaders;

    /**
     * @param array<array-key, string> $headers       the headers, of which the default and the named ones are kept
     * @param ?string                  $clientAddress the address an anonymizer made, see anonymized()
     * @param list<array-key>          $extraHeaders  the names of the headers kept beside {@see self::DEFAULT_HEADERS};
     *                                                an integer is a numeric name read from the key of an array
     */
    public function __construct(
        string $method,
        string $url,
        ?string $route = null,
        array $headers = [],
        ?string $clientAddress = null,
        array $extraHeaders = [],
    ) {
        $this->method = strtoupper(Text::clip($method, 16));
        $this->url = Text::clip($url, self::MAX_URL_LENGTH);
        $this->route = null === $route ? null : Text::clip($route, 255);
        $this->clientAddress = null === $clientAddress ? null : Text::clip($clientAddress, 64);
        $allowed = array_diff([...self::DEFAULT_HEADERS, ...array_map(static fn (int|string $name): string => strtolower((string) $name), $extraHeaders)], self::CLIENT_ADDRESS_HEADERS);
        $kept = [];

        foreach ($headers as $name => $value) {
            $name = strtolower((string) $name);

            if (\in_array($name, $allowed, true)) {
                $kept[$name] = Text::clip($value, self::MAX_HEADER_LENGTH);
            }
        }

        $this->headers = \array_slice($kept, 0, self::MAX_HEADERS, true);
        $this->extraHeaders = array_values(array_diff(array_keys($this->headers), self::DEFAULT_HEADERS));
    }

    /**
     * The summary with the client's raw address turned into what the anonymizer keeps; a text that is not an address
     * keeps nothing.
     *
     * @param array<array-key, string> $headers
     * @param list<string>             $extraHeaders the names of the headers kept beside {@see self::DEFAULT_HEADERS}
     */
    public static function anonymized(string $method, string $url, ?string $route, array $headers, #[SensitiveParameter] ?string $clientAddress, IpAnonymizer $anonymizer, array $extraHeaders = []): self
    {
        $address = null === $clientAddress ? null : IpAddress::tryParse($clientAddress);

        return new self($method, $url, $route, $headers, $address instanceof IpAddress ? $anonymizer->anonymize($address) : null, $extraHeaders);
    }
}
