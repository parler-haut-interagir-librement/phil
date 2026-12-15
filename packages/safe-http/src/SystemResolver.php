<?php

declare(strict_types=1);

namespace Phil\SafeHttp;

use Override;

/**
 * The resolver of the system, as `NoPrivateNetworkHttpClient` asks it: the first IPv4 address, else the first IPv6.
 *
 * PHP cannot stop a system lookup, so the timeout is not applied to it: the resolver's own configuration bounds it
 * (`options timeout:1 attempts:2` of `resolv.conf`), and `SafeHttpClient` refuses to connect once the lookup has used
 * up the whole duration. A resolver that can be stopped is passed to `SafeHttpClient` in its place.
 */
final readonly class SystemResolver implements HostResolver
{
    #[Override]
    public function resolve(string $host, float $timeout): ?string
    {
        // gethostbynamel() answers false, or a list of one address at least.
        $ipv4 = gethostbynamel($host);

        if (false !== $ipv4) {
            return $ipv4[0];
        }

        $records = @dns_get_record($host, \DNS_AAAA);
        $ipv6 = \is_array($records) ? $records[0]['ipv6'] ?? null : null;

        return \is_string($ipv6) ? $ipv6 : null;
    }
}
