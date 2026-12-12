<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Domain\ValueObject;

use Phil\CommerceBundle\Domain\Payment\GatewayCapability;

/**
 * The capabilities of one gateway, each once, in the order of `GatewayCapability`.
 */
final readonly class GatewayCapabilities
{
    /**
     * @param list<GatewayCapability> $capabilities
     */
    private function __construct(
        private array $capabilities,
    ) {
    }

    public static function of(GatewayCapability ...$capabilities): self
    {
        return new self(array_values(array_filter(
            GatewayCapability::cases(),
            static fn (GatewayCapability $capability): bool => \in_array($capability, $capabilities, true),
        )));
    }

    public function has(GatewayCapability $capability): bool
    {
        return \in_array($capability, $this->capabilities, true);
    }

    /**
     * @return list<GatewayCapability>
     */
    public function all(): array
    {
        return $this->capabilities;
    }
}
