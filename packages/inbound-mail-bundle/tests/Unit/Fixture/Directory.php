<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Tests\Unit\Fixture;

use Override;
use Phil\InboundMailBundle\Domain\Contract\SenderDirectoryInterface;
use Phil\InboundMailBundle\Domain\Routing\RouteMatch;

/**
 * Knows the addresses it is given, and records what it is asked.
 */
final class Directory implements SenderDirectoryInterface
{
    /**
     * @var list<array{string, string}>
     */
    public array $asked = [];

    /**
     * @param list<string> $known
     */
    public function __construct(
        private readonly array $known = [],
    ) {
    }

    #[Override]
    public function knows(string $address, RouteMatch $route): bool
    {
        $this->asked[] = [$address, $route->route->name];

        return \in_array($address, $this->known, true);
    }
}
