<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Application\Contract;

use Phil\CommerceBundle\Domain\ValueObject\OrderLine;

/**
 * Whether an order line leaves in a parcel. `Shipments` ships, counts and states only the lines that every
 * `LineShipping` says ship: an order of two games, a workshop and its delivery is partial once the games left, not
 * before the workshop does, and an order of the workshop alone needs no shipment. With none, every line ships.
 *
 * A module that sells what nobody ships — a download, a service, a gift card sent by email — says so for its own lines,
 * and answers `true` for every line it does not know. A service implementing it is tagged
 * `phil_commerce_logistics.line_shipping` by autoconfiguration.
 */
interface LineShipping
{
    public function ships(OrderLine $line): bool;
}
