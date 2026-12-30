<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Domain\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * The lock of an order's returns: one row per order, which each request of a return changes before it reads the
 * returns already holding units. Two requests of one order made at once over the same reads change the same row, and
 * its version refuses the second flush; the first request of an order inserts it, and its key refuses the second
 * insert. Either way the two requests cannot both hold the same units.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
final class ReturnOrderLock
{
    public const string TABLE = 'phil_commerce_return_order_lock';

    /** How many requests took the lock: what changes the row each time. */
    #[ORM\Column(name: 'requests', type: 'integer')]
    private int $requests = 1;

    #[ORM\Version]
    #[ORM\Column(name: 'version', type: 'integer')]
    private int $version = 1;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'order_number', length: 64)]
        public readonly string $orderNumber,
    ) {
    }

    /**
     * The lock of an order no request took yet, taken by the first.
     */
    public static function take(string $orderNumber): self
    {
        return new self($orderNumber);
    }

    /**
     * Takes the lock again, for another request of the order.
     */
    public function retake(): void
    {
        ++$this->requests;
    }

    public function requests(): int
    {
        return $this->requests;
    }
}
