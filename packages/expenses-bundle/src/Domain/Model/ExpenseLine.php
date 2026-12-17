<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\ExpensesBundle\Domain\Exception\ExpenseRefused;
use Phil\ExpensesBundle\Domain\Policy\Distance;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * One expense of a claim: an amount spent, or a distance driven at the policy's rate, in a category of the policy,
 * with the recoverable taxes its amount includes.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_expense_line')]
final class ExpenseLine
{
    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'claim_id', length: 36)]
        public readonly string $claimId,
        #[ORM\Id]
        #[ORM\Column(name: 'position', type: 'integer')]
        public readonly int $position,
        #[ORM\Column(name: 'category', length: 64)]
        public readonly string $category,
        #[ORM\Column(name: 'incurred_on', type: 'date_immutable')]
        public readonly DateTimeImmutable $incurredOn,
        #[ORM\Column(name: 'description', length: 255)]
        public readonly string $description,
        #[ORM\Column(name: 'amount', type: 'bigint')]
        private readonly int $amount,
        #[ORM\Column(name: 'currency', length: 3)]
        private readonly string $currency,
        #[ORM\Column(name: 'recoverable_tax', type: 'bigint')]
        private readonly int $recoverableTax,
        #[ORM\Column(name: 'distance_tenths', type: 'integer', nullable: true)]
        private readonly ?int $distanceTenths,
    ) {
        if ('' === trim($description) || mb_strlen($description) > 255) {
            throw ExpenseRefused::invalid('description', 'it is 1 to 255 characters');
        }

        if ($amount < 1) {
            throw ExpenseRefused::invalid('amount', 'it is above zero');
        }
    }

    public static function spent(string $claimId, int $position, string $category, DateTimeImmutable $incurredOn, string $description, Money $amount, Money $recoverableTax): self
    {
        return new self($claimId, $position, $category, $incurredOn, $description, $amount->minorUnits, $amount->currency->code, $recoverableTax->minorUnits, null);
    }

    public static function driven(string $claimId, int $position, string $category, DateTimeImmutable $incurredOn, string $description, Distance $distance, Money $amount): self
    {
        return new self($claimId, $position, $category, $incurredOn, $description, $amount->minorUnits, $amount->currency->code, 0, $distance->tenths);
    }

    public function amount(): Money
    {
        return Money::of($this->amount, Currency::of($this->currency));
    }

    public function recoverableTax(): Money
    {
        return Money::of($this->recoverableTax, Currency::of($this->currency));
    }

    /**
     * The distance of a line of mileage; null for an amount spent.
     */
    public function distance(): ?Distance
    {
        return null === $this->distanceTenths ? null : Distance::ofTenths($this->distanceTenths);
    }
}
