<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Domain;

use DateTimeImmutable;
use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * The limits of one code, apart from its offer: how many uses, for whom, when, and how much discount in all.
 *
 * A code once per customer stays public, but each customer uses it once; a guest, who cannot be told from another, may
 * not use it.
 */
final readonly class Terms
{
    /**
     * @param int|null               $maxUses           how many purchases may use the code; `null` for no limit
     * @param string|null            $customer          the stable identifier of the only customer who may use it
     * @param bool                   $firstPurchaseOnly whether only a first purchase may use it
     * @param DateTimeImmutable|null $startsAt          when it opens; `null` at once
     * @param DateTimeImmutable|null $endsAt            when it closes, excluded; `null` never
     * @param Money|null             $budget            how much discount the code gives in all, its uses together
     * @param string|null            $label             a label for the people who manage the codes: a batch, a partner
     * @param bool                   $oncePerCustomer   whether each customer may use it once only
     */
    public function __construct(
        public ?int $maxUses = null,
        public ?string $customer = null,
        public bool $firstPurchaseOnly = false,
        public ?DateTimeImmutable $startsAt = null,
        public ?DateTimeImmutable $endsAt = null,
        public ?Money $budget = null,
        public ?string $label = null,
        public bool $oncePerCustomer = false,
    ) {
        if (null !== $maxUses && $maxUses < 1) {
            throw InvalidCoupon::because(\sprintf('A code allows one use or more; %d does not.', $maxUses));
        }

        if (null !== $customer && ('' === $customer || \strlen($customer) > 128)) {
            throw InvalidCoupon::because('The customer of a code is named by 1 to 128 bytes.');
        }

        if ($startsAt instanceof DateTimeImmutable && $endsAt instanceof DateTimeImmutable && $endsAt <= $startsAt) {
            throw InvalidCoupon::because('A code closes after it opens.');
        }

        if ($budget instanceof Money && !$budget->isPositive()) {
            throw InvalidCoupon::because('The budget of a code is a positive amount.');
        }

        if (null !== $label && ('' === $label || mb_strlen($label) > 64 || !mb_check_encoding($label, 'UTF-8'))) {
            throw InvalidCoupon::because('The label of a code holds 1 to 64 characters.');
        }
    }

    /**
     * The same limits, for this customer only: a code handed to one person.
     */
    public function forCustomer(string $customer): self
    {
        return new self($this->maxUses, $customer, $this->firstPurchaseOnly, $this->startsAt, $this->endsAt, $this->budget, $this->label, $this->oncePerCustomer);
    }

    /**
     * @return array{max_uses: int|null, customer: string|null, first_purchase_only: bool, starts_at: string|null, ends_at: string|null, budget: int|null, budget_currency: string|null, label: string|null, once_per_customer: bool}
     */
    public function toArray(): array
    {
        return [
            'max_uses' => $this->maxUses,
            'customer' => $this->customer,
            'first_purchase_only' => $this->firstPurchaseOnly,
            'starts_at' => Values::date($this->startsAt),
            'ends_at' => Values::date($this->endsAt),
            'budget' => $this->budget?->minorUnits,
            'budget_currency' => $this->budget?->currency->code,
            'label' => $this->label,
            'once_per_customer' => $this->oncePerCustomer,
        ];
    }

    /**
     * Reads back what `toArray()` wrote, checking it again. Terms written before 0.2 have no `once_per_customer`.
     *
     * @param array<array-key, mixed> $values
     */
    public static function fromArray(array $values): self
    {
        $budget = Values::nullableInt($values, 'budget');

        return new self(
            Values::nullableInt($values, 'max_uses'),
            Values::nullableString($values, 'customer'),
            Values::bool($values, 'first_purchase_only'),
            Values::nullableDate($values, 'starts_at'),
            Values::nullableDate($values, 'ends_at'),
            null === $budget ? null : Money::of($budget, Currency::of(Values::string($values, 'budget_currency'))),
            Values::nullableString($values, 'label'),
            \array_key_exists('once_per_customer', $values) && Values::bool($values, 'once_per_customer'),
        );
    }
}
