<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Domain\ValueObject;

use Phil\CommerceReturnsBundle\Domain\Rma\ItemCondition;
use Phil\CommerceReturnsBundle\Domain\Rma\ReturnReason;
use Phil\Ddd\Exception\InvalidValue;

/**
 * One line of a return: which order line, how many units, why — the module's reason, and the shop's own when it named
 * one —, and — once received — in what condition. It keeps
 * what the order line came to, adjustments on it included, how many units it held and how many earlier returns
 * already took: the value of the units returned is their share of it, so that the returns of one line, each rounded,
 * add up to what the line came to.
 *
 * The units of a line are numbered from 0, and each is worth the minor units its number gives it. A return takes the
 * numbers no other return holds, the ones a cancelled return left first, so that no minor unit is lost or given twice.
 */
final readonly class ReturnLine
{
    private function __construct(
        public string $line,
        public int $quantity,
        public ReturnReason $reason,
        public int $linePaid,
        public int $lineQuantity,
        public int $returnedBefore,
        public ?ItemCondition $condition,
        public ?string $shopReason,
        /** @var list<array{int, int}> the runs of units returned, each its first number and how many */
        public array $units,
    ) {
    }

    /**
     * @param string                $line           the order line, as `SellableReference::value()` gives it: `product:TEA-1`, or
     *                                              `product.fingerprint:SHIRT` for a configured line
     * @param int                   $linePaid       what the whole order line came to, in minor units, its promotions and taxes included
     * @param int                   $returnedBefore the units of the line that earlier returns of the order still hold
     * @param ?string               $shopReason     the code of the shop's reason of return, under `$reason`
     * @param list<array{int, int}> $taken          the runs of units those returns hold, each its first number and how many; the
     *                                              first `$returnedBefore` when none is given
     */
    public static function of(string $line, int $quantity, ReturnReason $reason, int $linePaid, int $lineQuantity, int $returnedBefore = 0, ?string $shopReason = null, array $taken = []): self
    {
        if ($returnedBefore < 0 || $returnedBefore >= $lineQuantity) {
            throw InvalidValue::because(\sprintf('Earlier returns of %s took 0 to %d units; %d is refused.', $line, $lineQuantity - 1, $returnedBefore));
        }

        if ($quantity < 1 || $quantity > $lineQuantity - $returnedBefore) {
            throw InvalidValue::because(\sprintf('A return line takes back 1 to %d units of %s; %d is refused.', $lineQuantity - $returnedBefore, $line, $quantity));
        }

        if ($linePaid < 0) {
            throw InvalidValue::because(\sprintf('The line %s came to zero or more.', $line));
        }

        if (null !== $shopReason && 1 !== preg_match('/^[a-z0-9_]{1,32}$/D', $shopReason)) {
            throw InvalidValue::because(\sprintf('The line %s names a reason of the shop of 1 to 32 lowercase letters, digits and underscores.', $line));
        }

        return new self($line, $quantity, $reason, $linePaid, $lineQuantity, $returnedBefore, null, $shopReason, self::free($quantity, [] === $taken ? [[0, $returnedBefore]] : $taken));
    }

    public function receivedAs(ItemCondition $condition): self
    {
        return new self($this->line, $this->quantity, $this->reason, $this->linePaid, $this->lineQuantity, $this->returnedBefore, $condition, $this->shopReason, $this->units);
    }

    /**
     * The value of the units returned. The returns of a whole line add up to what it came to, to the minor unit,
     * whichever were cancelled and asked for again.
     */
    public function value(): int
    {
        return $this->shareOf($this->linePaid);
    }

    /**
     * The part of an amount of the whole line that belongs to the units returned: for each run of units, the share up to
     * its last less the share before its first, each to the nearest minor unit, halves up.
     */
    public function shareOf(int $amount): int
    {
        $upTo = fn (int $units): int => intdiv(2 * $amount * $units + $this->lineQuantity, 2 * $this->lineQuantity);

        return array_sum(array_map(static fn (array $run): int => $upTo($run[0] + $run[1]) - $upTo($run[0]), $this->units));
    }

    /**
     * @return array{line: string, quantity: int, reason: string, line_paid: int, line_quantity: int, returned_before: int, condition: ?string, shop_reason: ?string, units: list<array{int, int}>}
     */
    public function toArray(): array
    {
        return ['line' => $this->line, 'quantity' => $this->quantity, 'reason' => $this->reason->value, 'line_paid' => $this->linePaid, 'line_quantity' => $this->lineQuantity, 'returned_before' => $this->returnedBefore, 'condition' => $this->condition?->value, 'shop_reason' => $this->shopReason, 'units' => $this->units];
    }

    /**
     * Lines written before the shop's reasons have no `shop_reason`; those written before the units were numbered took
     * the ones that follow `returned_before`.
     *
     * @param array{line: string, quantity: int, reason: string, line_paid: int, line_quantity: int, returned_before?: int, condition: ?string, shop_reason?: ?string, units?: list<array{int, int}>} $data
     */
    public static function fromArray(array $data): self
    {
        $line = self::of($data['line'], $data['quantity'], ReturnReason::from($data['reason']), $data['line_paid'], $data['line_quantity'], $data['returned_before'] ?? 0, $data['shop_reason'] ?? null);
        $condition = null === $data['condition'] ? null : ItemCondition::from($data['condition']);

        return new self($line->line, $line->quantity, $line->reason, $line->linePaid, $line->lineQuantity, $line->returnedBefore, $condition, $line->shopReason, $data['units'] ?? $line->units);
    }

    /**
     * The first units not taken, as runs. The runs taken may overlap: before the units were numbered, a return asked
     * for after a cancellation could be given the units of another.
     *
     * @param list<array{int, int}> $taken
     *
     * @return list<array{int, int}>
     */
    private static function free(int $quantity, array $taken): array
    {
        sort($taken);
        $runs = [];
        $next = 0;

        foreach ($taken as [$first, $count]) {
            $run = min($first - $next, $quantity);

            if ($run > 0) {
                $runs[] = [$next, $run];
                $quantity -= $run;
            }

            $next = max($next, $first + $count);
        }

        return 0 === $quantity ? $runs : [...$runs, [$next, $quantity]];
    }
}
