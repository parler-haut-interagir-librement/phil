<?php

declare(strict_types=1);

namespace Phil\CommerceConsignmentBundle\Domain\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * The lock of a consignor's payouts in a currency: one row, which each payout changes before it reads the balance. Of
 * two payouts written at once over the same balance, the version refuses the second flush; for the first payout ever
 * written, the key refuses the second insert.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_commerce_consignment_payout_lock')]
final class ConsignorPayoutLock
{
    /** How many payouts took the lock: what changes the row each time. */
    #[ORM\Column(name: 'payouts', type: 'integer')]
    private int $payouts = 1;

    #[ORM\Version]
    #[ORM\Column(name: 'version', type: 'integer')]
    private int $version = 1;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'consignor', length: 64)]
        public readonly string $consignor,
        #[ORM\Id]
        #[ORM\Column(name: 'currency', length: 3, options: ['fixed' => true])]
        public readonly string $currency,
    ) {
    }

    /**
     * The lock no payout took yet, taken by the first.
     */
    public static function take(string $consignor, string $currency): self
    {
        return new self($consignor, $currency);
    }

    public function retake(): void
    {
        ++$this->payouts;
    }

    public function payouts(): int
    {
        return $this->payouts;
    }
}
