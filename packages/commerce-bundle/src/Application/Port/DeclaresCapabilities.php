<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Application\Port;

use Phil\CommerceBundle\Domain\ValueObject\GatewayCapabilities;

/**
 * A gateway that says what its processor, as configured, can do: `Payments` refuses what it does not declare before
 * asking it, and an application reads it to offer only what the processor does — a partial refund, a capture later,
 * a charge without the buyer.
 *
 * A gateway that declares nothing is read by its ports: a refund, whole or partial, for any; a capture later, whole or
 * partial, for a `CapturingGateway`; a charge without the buyer for an `OffSessionGateway`.
 */
interface DeclaresCapabilities
{
    public function capabilities(): GatewayCapabilities;
}
