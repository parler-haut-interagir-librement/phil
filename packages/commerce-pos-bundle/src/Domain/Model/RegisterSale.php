<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\CommercePosBundle\Domain\ValueObject\RegisterPerson;
use Phil\Ddd\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * An order rung up at a register, in a session: what the session's report counts as its sales, the tip it took —
 * kept here, so that the report reads no order —, the sale preset it was sold under, and what the customer saved on
 * prices struck through, which a receipt printed again shows as it was.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_commerce_pos_sale')]
#[ORM\Index(columns: ['session'])]
final class RegisterSale
{
    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'order_number', length: 64)]
        public readonly string $orderNumber,
        #[ORM\Column(name: 'session', length: 36, options: ['fixed' => true])]
        public readonly string $session,
        #[ORM\Column(name: 'register', length: 32)]
        public readonly string $register,
        #[ORM\Column(name: 'by_whom', length: 255)]
        public readonly string $by,
        #[ORM\Column(name: 'rung_at', type: 'datetime_utc_immutable')]
        public readonly DateTimeImmutable $rungAt,
        #[ORM\Column(name: 'tip', type: 'bigint')]
        private readonly int $tipMinorUnits,
        #[ORM\Column(name: 'currency', length: 3, options: ['fixed' => true])]
        private readonly string $currencyCode,
        #[ORM\Column(name: 'preset', length: 32, nullable: true)]
        public readonly ?string $preset,
        #[ORM\Column(name: 'savings', type: 'bigint', options: ['default' => 0])]
        private readonly int $savingsMinorUnits,
    ) {
    }

    /**
     * @param Money|null  $tip     the tip the order took, in the session's currency; none by default
     * @param string|null $preset  the code of the sale preset it was sold under, if any
     * @param Money|null  $savings what the prices struck through took off, in the session's currency; none by default
     */
    public static function of(string $orderNumber, CashSession $session, string $by, DateTimeImmutable $at, ?Money $tip = null, ?string $preset = null, ?Money $savings = null): self
    {
        $tip ??= Money::zero($session->currency());
        $savings ??= Money::zero($session->currency());

        if ($tip->isNegative() || !$tip->currency->equals($session->currency())) {
            throw InvalidValue::because(\sprintf('The tip of the sale %s is zero or more, in %s.', $orderNumber, $session->currency()->code));
        }

        if ($savings->isNegative() || !$savings->currency->equals($session->currency())) {
            throw InvalidValue::because(\sprintf('The savings of the sale %s are zero or more, in %s.', $orderNumber, $session->currency()->code));
        }

        return new self($orderNumber, $session->id, $session->register, RegisterPerson::checked($by), $at, $tip->minorUnits, $tip->currency->code, $preset, $savings->minorUnits);
    }

    public function tip(): Money
    {
        return Money::of($this->tipMinorUnits, Currency::of($this->currencyCode));
    }

    /**
     * What the customer saved on prices struck through: the receipt's "You save", never taken off the total again.
     */
    public function savings(): Money
    {
        return Money::of($this->savingsMinorUnits, Currency::of($this->currencyCode));
    }
}
