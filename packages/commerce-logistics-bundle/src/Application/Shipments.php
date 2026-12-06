<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Order\OrderState;
use Phil\CommerceBundle\Domain\ValueObject\OrderLine;
use Phil\CommerceLogisticsBundle\Application\Contract\LineShipping;
use Phil\CommerceLogisticsBundle\Application\Contract\ShipmentAuthorization;
use Phil\CommerceLogisticsBundle\Application\Contract\ShipmentForcing;
use Phil\CommerceLogisticsBundle\Domain\Contract\LineCancellationRepository;
use Phil\CommerceLogisticsBundle\Domain\Delivery\FulfilmentState;
use Phil\CommerceLogisticsBundle\Domain\Delivery\LineProgress;
use Phil\CommerceLogisticsBundle\Domain\Delivery\TrackingCorrection;
use Phil\CommerceLogisticsBundle\Domain\Event\ShipmentForced;
use Phil\CommerceLogisticsBundle\Domain\Event\ShipmentTracked;
use Phil\CommerceLogisticsBundle\Domain\Event\ShipmentTrackingCorrected;
use Phil\CommerceLogisticsBundle\Domain\Exception\StockRefused;
use Phil\CommerceLogisticsBundle\Domain\Model\LineCancellation;
use Phil\CommerceLogisticsBundle\Domain\Model\Shipment;
use Phil\CommerceLogisticsBundle\Domain\Repository\ShipmentRepository;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * An order leaving in one parcel or several: each shipment names how many units of which lines leave, takes them
 * off the shelf from the order's reservations, and keeps the carrier and the tracking number.
 *
 * - **An order leaves once authorized**: the `ShipmentAuthorization` answers, by default once the payments cover what
 *   the order is due; an unpaid order, or one with a deposit only, stays.
 * - **A forced shipment needs a permission**: `force()` ships what no authorization lets leave, for whoever
 *   `ShipmentForcing` allows — nobody by default —, keeps who forced it and why on the shipment, and announces it by
 *   `ShipmentForced`.
 * - **Only what leaves in a parcel counts**: a line that a `LineShipping` says does not ship — a workshop, a download —
 *   is never shipped, left or counted in the order's state; an order of such lines alone needs no shipment.
 * - **The rest of a line may be cancelled**: `cancelLeft()` keeps the units that will no longer leave, gives back
 *   their reservations, and the line reads « 10 ordered · 6 shipped · 4 cancelled · 0 left » by `progress()`; an
 *   order whose every unit left or was cancelled is shipped, or needs no shipment when nothing of it left.
 * - **A tracking number may come after the parcel**: `track()` enters the receipt's number of a parcel dropped off at
 *   the counter, once, and announces it by `ShipmentTracked`; `correctTracking()` replaces a wrong one, kept on the
 *   shipment with who and why, and announces it by `ShipmentTrackingCorrected`.
 */
final readonly class Shipments
{
    public function __construct(
        private Stock $stock,
        private ShipmentRepository $shipments,
        private ShipmentAuthorization $authorization,
        private ShipmentForcing $forcing = new DenyShipmentForcing(),
        private ?EventDispatcherInterface $dispatcher = null,
        private LineShipping $lineShipping = new EveryLineShipping(),
        private ?LineCancellationRepository $cancellations = null,
    ) {
    }

    /**
     * Ships an order the authorization lets leave.
     *
     * @param array<string, int>|null $lines units by order line, as `type:id`; every unit left by default
     *
     * @throws StockRefused when the order is not placed or not authorized, or the lines are not left to ship
     */
    public function ship(Order $order, DateTimeImmutable $at, ?array $lines = null, ?string $carrier = null, ?string $tracking = null): Shipment
    {
        $this->checkPlaced($order);

        if (!$this->authorization->authorizes($order)) {
            throw StockRefused::notAuthorized($order->number);
        }

        return $this->leave($order, Shipment::of($order->number, $this->linesOf($order, $lines), $at, $carrier, $tracking), $at);
    }

    /**
     * Ships an order whatever the authorization says, for whoever `ShipmentForcing` allows; the shipment keeps who
     * forced it and why, and `ShipmentForced` announces it once kept.
     *
     * @param string                  $actor  the stable identifier of who forces the shipment
     * @param string                  $reason why, on one line: 1 to 255 characters
     * @param array<string, int>|null $lines  units by order line, as `type:id`; every unit left by default
     *
     * @throws StockRefused when the actor may not force it, the order is not placed, or the lines are not left to ship
     */
    public function force(Order $order, string $actor, string $reason, DateTimeImmutable $at, ?array $lines = null, ?string $carrier = null, ?string $tracking = null): Shipment
    {
        $this->checkPlaced($order);

        if (!$this->forcing->allows($order, $actor)) {
            throw StockRefused::forcingRefused($order->number);
        }

        $shipment = $this->leave($order, Shipment::forced($order->number, $this->linesOf($order, $lines), $at, $actor, $reason, $carrier, $tracking), $at);
        $this->dispatcher?->dispatch(new ShipmentForced($shipment->id, $order->number, $actor, $at));

        return $shipment;
    }

    /**
     * Whether the order may leave now, without forcing it: what a page asks before it offers to ship.
     */
    public function isAuthorized(Order $order): bool
    {
        return OrderState::Placed === $order->state() && $this->authorization->authorizes($order);
    }

    /**
     * Cancels units of a line not shipped yet: the rest to deliver, every unit left by default. Its reservations give
     * the units back, newest first; what was ordered and what left stay as they were.
     *
     * @param string   $line     the order line, as `type:id`
     * @param int|null $quantity the units cancelled, within what is left to deliver; all of them by default
     *
     * @throws StockRefused when no repository keeps the cancellations, the order is not placed, the line does not ship
     *                      or nothing that much of it is left
     */
    public function cancelLeft(Order $order, string $line, DateTimeImmutable $at, ?int $quantity = null): LineCancellation
    {
        if (!$this->cancellations instanceof LineCancellationRepository) {
            throw StockRefused::cancellationsNotKept();
        }

        $this->checkPlaced($order);
        $left = $this->left($order);
        $orderLine = $this->lineOf($order, $line) ?? throw StockRefused::notInOrder($order->number, $line);

        if (!\array_key_exists($line, $left)) {
            throw StockRefused::notShipping($order->number, $line);
        }

        $quantity ??= $left[$line];

        if ($quantity < 1 || $quantity > $left[$line]) {
            throw StockRefused::overCancelled($line, $quantity, $left[$line]);
        }

        $cancellation = LineCancellation::of($order->number, $line, $quantity, $at);
        if ('product' === $orderLine->reference->type) {
            $this->stock->releasePart($order->number, $orderLine->reference->id, $quantity, $at);
        }

        $this->cancellations->addCancellation($cancellation);

        return $cancellation;
    }

    /**
     * Enters the tracking number of a parcel that left without one, from the receipt of the post office counter, and
     * announces it: the customer's tracking link exists from now on.
     *
     * @throws InvalidValue when the shipment already has a number, or this one is not valid
     */
    public function track(Shipment $shipment, string $tracking, DateTimeImmutable $at): Shipment
    {
        $shipment->track($tracking, $at);
        $this->dispatcher?->dispatch(new ShipmentTracked($shipment->id, $shipment->orderNumber, $at));

        return $shipment;
    }

    /**
     * Replaces a shipment's wrong tracking number, keeps the correction on the shipment and announces it: the customer
     * is sent the right link.
     *
     * @throws InvalidValue when the shipment has no number yet, the number is the same or not valid, or the actor or
     *                      the reason is not valid
     */
    public function correctTracking(Shipment $shipment, string $tracking, DateTimeImmutable $at, string $actor, string $reason): TrackingCorrection
    {
        $correction = $shipment->correctTracking($tracking, $at, $actor, $reason);
        $this->dispatcher?->dispatch(new ShipmentTrackingCorrected($shipment->id, $shipment->orderNumber, $at));

        return $correction;
    }

    /**
     * @return array<string, int> the units of each line that ships, neither shipped nor cancelled yet
     */
    public function left(Order $order): array
    {
        return array_map(static fn (LineProgress $progress): int => $progress->left, $this->progress($order));
    }

    /**
     * @return array<string, LineProgress> each line that ships: ordered, shipped, cancelled and left to deliver
     */
    public function progress(Order $order): array
    {
        $ordered = [];

        foreach ($this->shippingLines($order) as $line) {
            $ordered[$line->reference->value()] = $line->quantity;
        }

        $shipped = array_fill_keys(array_keys($ordered), 0);
        $cancelled = $shipped;

        foreach ($this->shipments->shipmentsOf($order->number) as $shipment) {
            foreach ($shipment->lines as $line => $quantity) {
                if (isset($shipped[$line])) {
                    $shipped[$line] += $quantity;
                }
            }
        }

        foreach ($this->cancellations?->cancellationsOf($order->number) ?? [] as $cancellation) {
            if (isset($cancelled[$cancellation->line])) {
                $cancelled[$cancellation->line] += $cancellation->quantity;
            }
        }

        $progress = [];

        foreach ($ordered as $line => $quantity) {
            $progress[$line] = new LineProgress($line, $quantity, $shipped[$line], $cancelled[$line]);
        }

        return $progress;
    }

    /**
     * How much of the order has left, of the lines that ship: `NotRequired` when none does, or when every unit was
     * cancelled before any left.
     */
    public function state(Order $order): FulfilmentState
    {
        $progress = $this->progress($order);
        $left = array_sum(array_map(static fn (LineProgress $line): int => $line->left, $progress));
        $shipped = array_sum(array_map(static fn (LineProgress $line): int => $line->shipped, $progress));

        return match (true) {
            0 === $left && 0 === $shipped => FulfilmentState::NotRequired,
            0 === $left => FulfilmentState::Shipped,
            0 === $shipped => FulfilmentState::Unshipped,
            default => FulfilmentState::Partial,
        };
    }

    private function checkPlaced(Order $order): void
    {
        if (OrderState::Placed !== $order->state()) {
            throw StockRefused::notShippable($order->number);
        }
    }

    /**
     * @param array<string, int>|null $lines
     *
     * @return array<string, int> the lines asked, each within what is left to ship
     */
    private function linesOf(Order $order, ?array $lines): array
    {
        $left = $this->left($order);
        $lines ??= array_filter($left, static fn (int $quantity): bool => $quantity > 0);

        foreach ($lines as $line => $quantity) {
            if (!\array_key_exists($line, $left)) {
                throw $this->lineOf($order, $line) instanceof OrderLine ? StockRefused::notShipping($order->number, $line) : StockRefused::notInOrder($order->number, $line);
            }

            if ($quantity > $left[$line]) {
                throw StockRefused::overShipped($line, $quantity, $left[$line]);
            }
        }

        return $lines;
    }

    /**
     * @return array<int, OrderLine> the lines of the order that leave in a parcel
     */
    private function shippingLines(Order $order): array
    {
        return array_filter($order->lines(), $this->lineShipping->ships(...));
    }

    private function lineOf(Order $order, string $line): ?OrderLine
    {
        return array_find($order->lines(), static fn (OrderLine $orderLine): bool => $line === $orderLine->reference->value());
    }

    /**
     * Takes the shipment's units off the shelf, then keeps it.
     */
    private function leave(Order $order, Shipment $shipment, DateTimeImmutable $at): Shipment
    {
        foreach ($order->lines() as $orderLine) {
            $reference = $orderLine->reference;

            if ('product' === $reference->type && isset($shipment->lines[$reference->value()])) {
                $this->stock->shipPart($order->number, $reference->id, $shipment->lines[$reference->value()], $at);
            }
        }

        $this->shipments->addShipment($shipment);

        return $shipment;
    }
}
