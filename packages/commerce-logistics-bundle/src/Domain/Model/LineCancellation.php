<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Symfony\Component\Uid\Uuid;

/**
 * Units of an order line that will no longer leave: the rest to deliver, cancelled after a first parcel or before
 * any. The line keeps what was ordered, the shipments what left; the cancellations are their own journal, so support
 * still finds the first request and the first parcel.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_commerce_logistics_line_cancellation')]
#[ORM\Index(columns: ['order_number'])]
final class LineCancellation
{
    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
        public readonly string $id,
        #[ORM\Column(name: 'order_number', length: 64)]
        public readonly string $orderNumber,
        /** The order line, as `SellableReference::value()` gives it. */
        #[ORM\Column(name: 'line', length: 255)]
        public readonly string $line,
        #[ORM\Column(name: 'quantity', type: 'integer')]
        public readonly int $quantity,
        #[ORM\Column(name: 'cancelled_at')]
        public readonly DateTimeImmutable $cancelledAt,
    ) {
    }

    /**
     * @param int $quantity the units cancelled, one or more
     */
    public static function of(string $orderNumber, string $line, int $quantity, DateTimeImmutable $at): self
    {
        if ($quantity < 1) {
            throw InvalidValue::because(\sprintf('A cancellation of %s cancels one unit or more; %d is refused.', $line, $quantity));
        }

        return new self(Uuid::v7()->toRfc4122(), $orderNumber, $line, $quantity, $at);
    }
}
