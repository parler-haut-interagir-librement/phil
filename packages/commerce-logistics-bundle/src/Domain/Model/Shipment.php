<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Domain\Model;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;
use Phil\CommerceBundle\Domain\ValueObject\Identifier;
use Phil\CommerceLogisticsBundle\Domain\Delivery\TrackingCorrection;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Symfony\Component\Uid\Uuid;

/**
 * A parcel that left for an order: how many units of which lines, the carrier and its tracking number. An order may
 * leave in several. A parcel dropped off at the post office counter leaves without its number, entered once from the
 * receipt: until then the customer has no tracking link, and an internal reference is never shown as one. A wrong
 * number is corrected, never silently: the shipment keeps the number replaced, who replaced it and why. A shipment
 * forced past the authorizations keeps who forced it and why: the shipments are their own journal.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_commerce_logistics_shipment')]
#[ORM\Index(columns: ['order_number'])]
final class Shipment
{
    /**
     * The tracking numbers replaced, oldest first; `null` until the first correction.
     *
     * @var non-empty-list<array{previous: string, corrected: string, at: string, actor: string, reason: string}>|null
     */
    #[ORM\Column(name: 'tracking_corrections', type: 'json', nullable: true)]
    private ?array $trackingCorrections = null;

    /**
     * @param array<string, int> $lines units by order line, as `SellableReference::value()` gives it: `type:id`, or
     *                                  `type.fingerprint:id` for a configured line
     */
    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
        public readonly string $id,
        #[ORM\Column(name: 'order_number', length: 64)]
        public readonly string $orderNumber,
        #[ORM\Column(name: 'line_items', type: 'json')]
        public readonly array $lines,
        #[ORM\Column(name: 'shipped_at')]
        public readonly DateTimeImmutable $shippedAt,
        #[ORM\Column(name: 'carrier', length: 64, nullable: true)]
        public readonly ?string $carrier,
        #[ORM\Column(name: 'tracking', length: 128, nullable: true)]
        public private(set) ?string $tracking,
        /** The stable identifier of who forced the shipment; `null` for a shipment an authorization let leave. */
        #[ORM\Column(name: 'forced_by', length: 255, nullable: true)]
        public readonly ?string $forcedBy = null,
        /** Why it was forced, on one line. */
        #[ORM\Column(name: 'force_reason', length: 255, nullable: true)]
        public readonly ?string $forceReason = null,
        /** When the tracking number was entered: when it left with one, or later, from the counter's receipt. */
        #[ORM\Column(name: 'tracked_at', nullable: true)]
        public private(set) ?DateTimeImmutable $trackedAt = null,
    ) {
    }

    /**
     * @param array<string, int> $lines units by order line, each one or more
     */
    public static function of(string $orderNumber, array $lines, DateTimeImmutable $at, ?string $carrier = null, ?string $tracking = null): self
    {
        if ([] === $lines) {
            throw InvalidValue::because(\sprintf('A shipment of %s holds at least one line.', $orderNumber));
        }

        foreach ($lines as $line => $quantity) {
            if ($quantity < 1) {
                throw InvalidValue::because(\sprintf('A shipment holds one unit of %s or more; %d is refused.', $line, $quantity));
            }
        }

        if (null !== $carrier && 1 !== preg_match('/^[\x20-\x7E]{1,64}$/D', $carrier)) {
            throw InvalidValue::because('A carrier is named in 1 to 64 printable ASCII characters.');
        }

        return new self(Uuid::v7()->toRfc4122(), $orderNumber, $lines, $at, $carrier, null === $tracking ? null : self::checkedTracking($tracking), trackedAt: null === $tracking ? null : $at);
    }

    /**
     * A shipment that no authorization let leave, forced by someone allowed to, for a reason.
     *
     * @param array<string, int> $lines units by order line, each one or more
     */
    public static function forced(string $orderNumber, array $lines, DateTimeImmutable $at, string $actor, string $reason, ?string $carrier = null, ?string $tracking = null): self
    {
        self::checkReason($reason, 'A forced shipment');

        $shipment = self::of($orderNumber, $lines, $at, $carrier, $tracking);

        return new self($shipment->id, $orderNumber, $shipment->lines, $at, $carrier, $tracking, Identifier::check($actor, 'actor'), $reason, $shipment->trackedAt);
    }

    /**
     * Enters the tracking number of a parcel that left without one — from the receipt of the post office counter. A
     * number already entered is never replaced.
     *
     * @throws InvalidValue when the shipment already has a number, or this one is not 1 to 128 visible ASCII characters
     */
    public function track(string $tracking, DateTimeImmutable $at): void
    {
        if (null !== $this->tracking) {
            throw InvalidValue::because(\sprintf('The shipment %s already has its tracking number.', $this->id));
        }

        $this->tracking = self::checkedTracking($tracking);
        $this->trackedAt = $at;
    }

    /**
     * Replaces a wrong tracking number — a digit mistyped from the counter's receipt, the label of another parcel — and
     * keeps the correction: the number replaced, the right one, when, who and why.
     *
     * @param string $actor  the stable identifier of who corrects it
     * @param string $reason why, 1 to 255 characters on one line
     *
     * @throws InvalidValue when the shipment has no number yet, the number is the same or not valid, or the actor or
     *                      the reason is not valid
     */
    public function correctTracking(string $tracking, DateTimeImmutable $at, string $actor, string $reason): TrackingCorrection
    {
        if (null === $this->tracking) {
            throw InvalidValue::because(\sprintf('The shipment %s has no tracking number to correct: track() enters it.', $this->id));
        }

        $tracking = self::checkedTracking($tracking);

        if ($tracking === $this->tracking) {
            throw InvalidValue::because(\sprintf('The shipment %s already has the tracking number %s.', $this->id, $tracking));
        }

        $actor = Identifier::check($actor, 'actor');
        self::checkReason($reason, 'A tracking correction');

        $correction = [
            'previous' => $this->tracking,
            'corrected' => $tracking,
            'at' => $at->setTimezone(new DateTimeZone('UTC'))->format(\DATE_ATOM),
            'actor' => $actor,
            'reason' => $reason,
        ];
        $this->trackingCorrections = [...$this->trackingCorrections ?? [], $correction];
        $this->tracking = $tracking;
        $this->trackedAt = $at;

        return $this->correction($correction);
    }

    /**
     * The tracking numbers replaced, oldest first.
     *
     * @return list<TrackingCorrection>
     */
    public function trackingCorrections(): array
    {
        return array_map($this->correction(...), $this->trackingCorrections ?? []);
    }

    /**
     * Whether the customer may follow the parcel: it has its tracking number.
     */
    public function isTracked(): bool
    {
        return null !== $this->tracking;
    }

    public function wasForced(): bool
    {
        return null !== $this->forcedBy;
    }

    public function quantityOf(string $line): int
    {
        return $this->lines[$line] ?? 0;
    }

    /**
     * @param array{previous: string, corrected: string, at: string, actor: string, reason: string} $correction
     */
    private function correction(array $correction): TrackingCorrection
    {
        return new TrackingCorrection($correction['previous'], $correction['corrected'], new DateTimeImmutable($correction['at']), $correction['actor'], $correction['reason']);
    }

    private static function checkReason(string $reason, string $what): void
    {
        if ('' === trim($reason) || mb_strlen($reason) > 255 || 1 !== preg_match('/^\P{Cc}+$/Du', $reason)) {
            throw InvalidValue::because($what.' has a reason: 1 to 255 characters on one line.');
        }
    }

    private static function checkedTracking(string $tracking): string
    {
        if (1 !== preg_match('/^[\x21-\x7E]{1,128}$/D', $tracking)) {
            throw InvalidValue::because('A tracking number is 1 to 128 visible ASCII characters.');
        }

        return $tracking;
    }
}
