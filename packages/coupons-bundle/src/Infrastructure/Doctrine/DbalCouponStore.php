<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Override;
use Phil\CouponsBundle\Domain\Code;
use Phil\CouponsBundle\Domain\Contract\CouponStore;
use Phil\CouponsBundle\Domain\Coupon;
use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Phil\CouponsBundle\Domain\Offer;
use Phil\CouponsBundle\Domain\Redemption;
use Phil\CouponsBundle\Domain\Terms;
use Phil\CouponsBundle\Domain\Values;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * The offers, coupons and uses in the tables of CouponTables, through Doctrine DBAL. A claim is one conditional
 * `UPDATE`, which counts the use only while the code is open, under its limit of uses and within its budget: two orders
 * placed at once never use a code beyond them, whatever the database's isolation level. A code once per customer
 * also takes a row of its customer, which a primary key keeps to one.
 */
final readonly class DbalCouponStore implements CouponStore
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function addOffer(Offer $offer): void
    {
        try {
            $this->connection->insert(CouponTables::OFFERS, ['id' => $offer->id, 'offer' => $this->json($offer->toArray())]);
        } catch (UniqueConstraintViolationException) {
            throw InvalidCoupon::because(\sprintf('An offer is named %s already.', $offer->id));
        }
    }

    #[Override]
    public function offer(string $id): ?Offer
    {
        $json = $this->connection->fetchOne('SELECT offer FROM '.CouponTables::OFFERS.' WHERE id = ?', [$id]);

        return false === $json ? null : Offer::fromArray($this->decode($json));
    }

    #[Override]
    public function add(Coupon $coupon): void
    {
        try {
            $this->connection->insert(CouponTables::CODES, [
                'code' => $coupon->code->value,
                'offer' => $coupon->offer,
                'source' => $coupon->source,
                'max_uses' => $coupon->terms->maxUses,
                'budget' => $coupon->terms->budget?->minorUnits,
                'uses' => $coupon->uses,
                'spent' => $coupon->spent,
                'archived' => $coupon->archived ? 1 : 0,
                'created_at' => Values::date($coupon->createdAt),
                'terms' => $this->json($coupon->terms->toArray()),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw InvalidCoupon::because(\sprintf('A coupon has the code %s or the source %s already.', $coupon->code->value, $coupon->source ?? '-'));
        }
    }

    #[Override]
    public function find(Code $code): ?Coupon
    {
        return $this->coupon($this->connection->fetchAssociative('SELECT * FROM '.CouponTables::CODES.' WHERE code = ?', [$code->value]));
    }

    #[Override]
    public function findBySource(string $source): ?Coupon
    {
        return $this->coupon($this->connection->fetchAssociative('SELECT * FROM '.CouponTables::CODES.' WHERE source = ?', [$source]));
    }

    #[Override]
    public function archive(Code $code): void
    {
        $this->connection->update(CouponTables::CODES, ['archived' => 1], ['code' => $code->value]);
    }

    #[Override]
    public function claim(Redemption $redemption): bool
    {
        try {
            return $this->connection->transactional(fn (): bool => $this->count($redemption));
        } catch (UniqueConstraintViolationException) {
            // The order claimed the code already, or the customer of a code once per customer did: the transaction is
            // rolled back, the first claim alone counts.
            return false;
        }
    }

    #[Override]
    public function redemption(Code $code, string $order): ?Redemption
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.CouponTables::REDEMPTIONS.' WHERE code = ? AND order_ref = ?', [$code->value, $order]);

        return false === $row ? null : $this->redemptionOf($row);
    }

    #[Override]
    public function usedBy(Code $code, string $customer): bool
    {
        return false !== $this->connection->fetchOne('SELECT 1 FROM '.CouponTables::REDEMPTIONS.' WHERE code = ? AND customer = ?', [$code->value, $customer]);
    }

    #[Override]
    public function release(string $order): array
    {
        return $this->connection->transactional(function () use ($order): array {
            $released = array_map(
                $this->redemptionOf(...),
                $this->connection->fetchAllAssociative('SELECT * FROM '.CouponTables::REDEMPTIONS.' WHERE order_ref = ? ORDER BY code', [$order]),
            );

            foreach ($released as $redemption) {
                $this->connection->executeStatement(
                    'UPDATE '.CouponTables::CODES.' SET uses = uses - 1, spent = spent - ? WHERE code = ?',
                    [$redemption->discount->minorUnits, $redemption->code->value],
                );
            }

            $this->connection->delete(CouponTables::REDEMPTIONS, ['order_ref' => $order]);
            $this->connection->delete(CouponTables::CUSTOMER_USES, ['order_ref' => $order]);

            return $released;
        });
    }

    /**
     * The claim, inside its transaction: the conditional `UPDATE` checks the limits of the code; a code once per
     * customer then takes its customer's row, and the use its row, whose primary keys refuse a second customer's use
     * and a second claim of the order by an exception that rolls the `UPDATE` back.
     */
    private function count(Redemption $redemption): bool
    {
        $terms = $this->connection->fetchOne('SELECT terms FROM '.CouponTables::CODES.' WHERE code = ?', [$redemption->code->value]);

        if (false === $terms) {
            return false;
        }

        $once = Terms::fromArray($this->decode($terms))->oncePerCustomer;

        if ($once && (null === $redemption->customer || $this->usedBy($redemption->code, $redemption->customer))) {
            return false;
        }

        $amount = $redemption->discount->minorUnits;
        $counted = $this->connection->executeStatement(
            'UPDATE '.CouponTables::CODES.' SET uses = uses + 1, spent = spent + ? WHERE code = ? AND archived = 0'
            .' AND (max_uses IS NULL OR uses < max_uses) AND (budget IS NULL OR spent + ? <= budget)',
            [$amount, $redemption->code->value, $amount],
        );

        if (1 !== $counted) {
            return false;
        }

        if ($once) {
            $this->connection->insert(CouponTables::CUSTOMER_USES, ['code' => $redemption->code->value, 'customer' => $redemption->customer, 'order_ref' => $redemption->order]);
        }

        $this->connection->insert(CouponTables::REDEMPTIONS, [
            'code' => $redemption->code->value,
            'order_ref' => $redemption->order,
            'customer' => $redemption->customer,
            'discount' => $amount,
            'currency' => $redemption->discount->currency->code,
            'redeemed_at' => Values::date($redemption->redeemedAt),
        ]);

        return true;
    }

    /**
     * @param array<string, mixed>|false $row
     */
    private function coupon(array|false $row): ?Coupon
    {
        if (false === $row) {
            return null;
        }

        return new Coupon(
            Code::of(Values::string($row, 'code')),
            Values::string($row, 'offer'),
            Terms::fromArray($this->decode($row['terms'])),
            Values::dateTime($row, 'created_at'),
            Values::nullableString($row, 'source'),
            $this->integer($row, 'uses'),
            $this->integer($row, 'spent'),
            1 === $this->integer($row, 'archived'),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function redemptionOf(array $row): Redemption
    {
        return new Redemption(
            Code::of(Values::string($row, 'code')),
            Values::string($row, 'order_ref'),
            Values::nullableString($row, 'customer'),
            Money::of($this->integer($row, 'discount'), Currency::of(Values::string($row, 'currency'))),
            Values::dateTime($row, 'redeemed_at'),
        );
    }

    /**
     * An integer column, which some drivers give as text.
     *
     * @param array<string, mixed> $row
     */
    private function integer(array $row, string $column): int
    {
        $value = $row[$column];

        if (\is_string($value) && 1 === preg_match('/^-?\d{1,19}$/D', $value)) {
            return (int) $value;
        }

        return \is_int($value) ? $value : throw InvalidCoupon::because(\sprintf('"%s" is not an integer.', $column));
    }

    /**
     * @param array<string, mixed> $values
     */
    private function json(array $values): string
    {
        return json_encode($values, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function decode(mixed $json): array
    {
        $values = \is_string($json) ? json_decode($json, true, flags: \JSON_THROW_ON_ERROR) : throw InvalidCoupon::because('the row is not text.');

        return \is_array($values) ? $values : throw InvalidCoupon::because('the row is not a JSON object.');
    }
}
