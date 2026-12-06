<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Phil\CommerceLogisticsBundle\Domain\Exception\StockRefused;
use Phil\CommerceLogisticsBundle\Domain\Stock\ReservationState;
use Symfony\Component\Uid\Uuid;

/**
 * Units of a SKU set aside at one location for one order, until they are shipped or given back, in whole or in part;
 * of those shipped, how many came back from the customer. A version column refuses two changes made over the same copy: two returns of one
 * order taken back at once, each to its own location, cannot both count the same units.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_commerce_logistics_reservation')]
#[ORM\Index(columns: ['order_number'])]
final class Reservation
{
    #[ORM\Column(name: 'state', length: 16, enumType: ReservationState::class)]
    private ReservationState $state = ReservationState::Held;

    #[ORM\Column(name: 'shipped', type: 'integer')]
    private int $shipped = 0;

    #[ORM\Column(name: 'returned', type: 'integer', options: ['default' => 0])]
    private int $returned = 0;

    /** The units given back before they left: the rest of a line cancelled, or the whole reservation released. */
    #[ORM\Column(name: 'released', type: 'integer', options: ['default' => 0])]
    private int $released = 0;

    #[ORM\Version]
    #[ORM\Column(name: 'version', type: 'integer', options: ['default' => 1])]
    private int $version = 1;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
        public readonly string $id,
        #[ORM\Column(name: 'order_number', length: 64)]
        public readonly string $orderNumber,
        #[ORM\Column(name: 'sku', length: 64)]
        public readonly string $sku,
        #[ORM\Column(name: 'location', length: 64)]
        public readonly string $location,
        #[ORM\Column(name: 'quantity', type: 'integer')]
        public readonly int $quantity,
    ) {
    }

    public static function hold(string $orderNumber, StockLevel $level, int $quantity): self
    {
        $level->reserve($quantity);

        return new self(Uuid::v7()->toRfc4122(), $orderNumber, $level->sku, $level->location, $quantity);
    }

    /**
     * Holds units beyond what the level has available: a SKU sold without stock. The units leave once received.
     */
    public static function backorder(string $orderNumber, StockLevel $level, int $quantity): self
    {
        $level->backorder($quantity);

        return new self(Uuid::v7()->toRfc4122(), $orderNumber, $level->sku, $level->location, $quantity);
    }

    public function state(): ReservationState
    {
        return $this->state;
    }

    /**
     * What is still held: the reservation less what already left and what was given back.
     */
    public function remaining(): int
    {
        return $this->quantity - $this->shipped - $this->released;
    }

    /**
     * The units given back before they left.
     */
    public function released(): int
    {
        return $this->released;
    }

    /**
     * The units that already left with the order.
     */
    public function shipped(): int
    {
        return $this->shipped;
    }

    /**
     * The units that left and came back from the customer.
     */
    public function returned(): int
    {
        return $this->returned;
    }

    /**
     * The units that left and may still come back: shipped less returned.
     */
    public function returnable(): int
    {
        return $this->shipped - $this->returned;
    }

    /**
     * Counts units that came back from the customer, never more than left and did not come back yet. The stock they
     * go back to is the caller's: `Stock::returnFromCustomer()`.
     */
    public function returnPart(int $quantity): void
    {
        if ($quantity < 1) {
            throw StockRefused::quantity($quantity);
        }

        if ($quantity > $this->returnable()) {
            throw StockRefused::overReturned($this->orderNumber, $this->sku, $quantity, $this->returnable());
        }

        $this->returned += $quantity;
    }

    /**
     * Gives back what is still held.
     */
    public function release(StockLevel $level): void
    {
        $this->checkHeld();
        $level->release($this->remaining());
        $this->released += $this->remaining();
        $this->state = ReservationState::Released;
    }

    /**
     * Gives back part of what is held: the rest of a line no longer delivered. Once nothing is held, the reservation
     * is shipped if some of it left, released otherwise.
     */
    public function releasePart(StockLevel $level, int $quantity): void
    {
        $this->checkHeld();

        if ($quantity < 1 || $quantity > $this->remaining()) {
            throw StockRefused::quantity($quantity);
        }

        $level->release($quantity);
        $this->released += $quantity;

        if (0 === $this->remaining()) {
            $this->state = 0 === $this->shipped ? ReservationState::Released : ReservationState::Shipped;
        }
    }

    /**
     * Sends what is still held.
     */
    public function ship(StockLevel $level): void
    {
        $this->shipPart($level, $this->remaining());
    }

    /**
     * Sends part of what is held: a partial shipment. Once nothing is left, the reservation is shipped.
     */
    public function shipPart(StockLevel $level, int $quantity): void
    {
        $this->checkHeld();

        if ($quantity < 1 || $quantity > $this->remaining()) {
            throw StockRefused::quantity($quantity);
        }

        $level->ship($quantity);
        $this->shipped += $quantity;

        if (0 === $this->remaining()) {
            $this->state = ReservationState::Shipped;
        }
    }

    private function checkHeld(): void
    {
        if (ReservationState::Held !== $this->state) {
            throw StockRefused::notHeld($this->id);
        }
    }
}
