<?php

declare(strict_types=1);

namespace Phil\SafeHttp\Tests\Unit;

use Override;
use Phil\SafeHttp\HostResolver;

/**
 * Gives one address, or none, after an optional wait, and remembers what it was asked.
 */
final class FixedResolver implements HostResolver
{
    /** @var list<string> */
    public array $hosts = [];

    /** @var list<float> */
    public array $timeouts = [];

    public function __construct(
        private readonly ?string $address,
        private readonly float $wait = 0.0,
    ) {
    }

    #[Override]
    public function resolve(string $host, float $timeout): ?string
    {
        $this->hosts[] = $host;
        $this->timeouts[] = $timeout;
        usleep((int) ($this->wait * 1e6));

        return $this->address;
    }
}
