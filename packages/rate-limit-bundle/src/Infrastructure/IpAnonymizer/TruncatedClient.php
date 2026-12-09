<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Infrastructure\IpAnonymizer;

use Override;
use Phil\IpAnonymizer\IpAddress;
use Phil\IpAnonymizer\Truncation;
use Phil\RateLimitBundle\Application\Contract\ClientAnonymizer;

/**
 * The client's network through the truncation of `phil/ip-anonymizer`, /24 and /48 by default: the operator sees where
 * an attack comes from without the log holding a person's address.
 */
final readonly class TruncatedClient implements ClientAnonymizer
{
    public function __construct(
        private Truncation $truncation,
    ) {
    }

    #[Override]
    public function anonymize(string $address): ?string
    {
        $parsed = IpAddress::tryParse($address);

        return $parsed instanceof IpAddress ? $this->truncation->anonymize($parsed) : null;
    }
}
