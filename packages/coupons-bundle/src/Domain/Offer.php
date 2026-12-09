<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Domain;

use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * The discount, kept apart from the codes that give it: one offer, many codes, each with its own limits — a code for
 * a flyer, a batch for a partner, one code per member.
 *
 * Its scopes name the items it covers, by reference: `ticket` covers `ticket` and every `ticket:…`; no scope covers
 * every item. An offer of the `Unlock` kind gives no discount: it names the hidden items its codes unlock, which the
 * application then shows.
 */
final readonly class Offer
{
    private const string ID = '/^[a-z0-9][a-z0-9_.-]{0,63}$/D';

    /**
     * @param list<string> $scopes
     * @param list<string> $unlocks
     */
    private function __construct(
        public string $id,
        public OfferKind $kind,
        public int $percent,
        public ?Money $amount,
        public array $scopes,
        public array $unlocks,
    ) {
        if (1 !== preg_match(self::ID, $id)) {
            throw InvalidCoupon::because(\sprintf('"%s" is not an offer identifier: up to 64 lowercase letters, digits, "_", "." or "-".', mb_scrub(mb_substr($id, 0, 80))));
        }
    }

    /**
     * @param int          $percent the percentage off, 100 for free
     * @param list<string> $scopes  the references covered; none for every item
     */
    public static function percentage(string $id, int $percent, array $scopes = []): self
    {
        if ($percent < 1 || $percent > 100) {
            throw InvalidCoupon::because(\sprintf('The offer %s takes 1 to 100 percent off; %d does not.', $id, $percent));
        }

        return new self($id, OfferKind::Percentage, $percent, null, Reference::list($scopes), []);
    }

    /**
     * @param list<string> $scopes the references covered; none for every item
     */
    public static function amount(string $id, Money $amount, array $scopes = []): self
    {
        if (!$amount->isPositive()) {
            throw InvalidCoupon::because(\sprintf('The offer %s takes a positive amount off.', $id));
        }

        return new self($id, OfferKind::Amount, 0, $amount, Reference::list($scopes), []);
    }

    /**
     * @param list<string> $unlocks the references of the hidden items the codes unlock
     */
    public static function unlock(string $id, array $unlocks): self
    {
        if ([] === $unlocks) {
            throw InvalidCoupon::because(\sprintf('The offer %s unlocks one item or more.', $id));
        }

        return new self($id, OfferKind::Unlock, 0, null, [], Reference::list($unlocks));
    }

    /**
     * Whether the offer covers the item of this reference.
     */
    public function covers(string $reference): bool
    {
        if ([] === $this->scopes) {
            return true;
        }

        return array_any($this->scopes, static fn (string $scope): bool => $reference === $scope || str_starts_with($reference, $scope.':'));
    }

    /**
     * The discount the offer gives on the purchase, before the budget of a code: `null` when nothing in the purchase is
     * covered, or when the offer's amount is in another currency. A percentage is rounded down to the minor unit.
     */
    public function discountOn(Purchase $purchase): ?Money
    {
        if (OfferKind::Unlock === $this->kind) {
            return Money::zero($purchase->currency);
        }

        $covered = $purchase->covered($this);

        if (!$covered->isPositive()) {
            return null;
        }

        if (!$this->amount instanceof Money) {
            $units = $covered->minorUnits;

            return Money::of(intdiv($units, 100) * $this->percent + intdiv($units % 100 * $this->percent, 100), $purchase->currency);
        }

        if (!$this->amount->currency->equals($purchase->currency)) {
            return null;
        }

        return $this->amount->isGreaterThan($covered) ? $covered : $this->amount;
    }

    /**
     * @return array{id: string, kind: string, percent: int, amount: int|null, currency: string|null, scopes: list<string>, unlocks: list<string>}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind->value,
            'percent' => $this->percent,
            'amount' => $this->amount?->minorUnits,
            'currency' => $this->amount?->currency->code,
            'scopes' => $this->scopes,
            'unlocks' => $this->unlocks,
        ];
    }

    /**
     * Reads back what `toArray()` wrote, checking it again.
     *
     * @param array<array-key, mixed> $values
     */
    public static function fromArray(array $values): self
    {
        $id = Values::string($values, 'id');
        $scopes = Values::strings($values, 'scopes');

        return match (OfferKind::tryFrom(Values::string($values, 'kind'))) {
            OfferKind::Percentage => self::percentage($id, Values::int($values, 'percent'), $scopes),
            OfferKind::Amount => self::amount($id, Money::of(Values::int($values, 'amount'), Currency::of(Values::string($values, 'currency'))), $scopes),
            OfferKind::Unlock => self::unlock($id, Values::strings($values, 'unlocks')),
            null => throw InvalidCoupon::because('"kind" is not a kind of offer.'),
        };
    }
}
