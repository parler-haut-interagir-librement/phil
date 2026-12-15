<?php

declare(strict_types=1);

namespace Phil\SafeHttp;

/**
 * Turns a host name into the address `SafeHttpClient` connects to, before each request, within the time that remains
 * of the read: the address is then checked against the private networks and pinned for the connection.
 */
interface HostResolver
{
    /**
     * @param float $timeout the seconds that remain of the whole duration; a resolver that can stop is held to them
     *
     * @return string|null an IPv4 or IPv6 address, or null when the name resolves to none
     */
    public function resolve(string $host, float $timeout): ?string;
}
