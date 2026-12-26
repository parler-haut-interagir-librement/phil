<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application;

/**
 * A request to an inbox, as the signature reads it.
 */
final readonly class InboundRequest
{
    /** @var array<string, string> */
    public array $headers;

    /**
     * @param string                $target  the path and query, as `(request-target)` signs them
     * @param array<string, string> $headers by name, in any case
     */
    public function __construct(
        public string $method,
        public string $target,
        array $headers,
        public string $body,
    ) {
        $this->headers = array_change_key_case($headers);
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }
}
