<?php

declare(strict_types=1);

namespace Phil\Milestones;

use DateTimeImmutable;
use Phil\Milestones\Exception\InvalidMilestone;

/**
 * An item made only when enough orders come before a deadline, such as a print on demand run or a session that opens
 * with enough learners. The application counts the orders taken before the deadline; the library says where the item
 * stands.
 */
final readonly class ProductionThreshold
{
    /** An item identifier: a letter or digit, then up to 127 letters, digits, `_`, `.`, `:` or `-`. */
    public const string ITEM_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,127}$/D';

    /**
     * @param int               $minimumOrders the orders that confirm the item, 1 or more
     * @param DateTimeImmutable $deadline      the instant orders stop counting, excluded
     *
     * @throws InvalidMilestone when the identifier or the minimum is outside its bounds
     */
    public function __construct(
        public string $itemId,
        public int $minimumOrders,
        public DateTimeImmutable $deadline,
    ) {
        if (1 !== preg_match(self::ITEM_PATTERN, $itemId)) {
            throw InvalidMilestone::because(\sprintf('An item identifier must be a letter or digit, then up to 127 letters, digits, "_", ".", ":" or "-"; "%s" is not.', substr($itemId, 0, 140)));
        }

        if ($minimumOrders < 1) {
            throw InvalidMilestone::because(\sprintf('The minimum of orders of the item "%s" is %d; it must be 1 or more.', $itemId, $minimumOrders));
        }
    }

    /**
     * Where the item stands with `$orders` taken before the deadline, at `$now`: confirmed as soon as the minimum is
     * reached, open before the deadline, cancelled from the deadline on.
     *
     * @throws InvalidMilestone when `$orders` is negative
     */
    public function status(int $orders, DateTimeImmutable $now): ProductionStatus
    {
        $this->checkOrders($orders);

        if ($orders >= $this->minimumOrders) {
            return ProductionStatus::Confirmed;
        }

        return $now < $this->deadline ? ProductionStatus::Open : ProductionStatus::Cancelled;
    }

    /**
     * The orders still missing with `$orders` taken, 0 once the minimum is reached.
     *
     * @throws InvalidMilestone when `$orders` is negative
     */
    public function remaining(int $orders): int
    {
        $this->checkOrders($orders);

        return max(0, $this->minimumOrders - $orders);
    }

    /**
     * Whether an order taken at `$at` counts: strictly before the deadline.
     */
    public function counts(DateTimeImmutable $at): bool
    {
        return $at < $this->deadline;
    }

    private function checkOrders(int $orders): void
    {
        if ($orders < 0) {
            throw InvalidMilestone::because(\sprintf('A number of orders is 0 or more; %d is not.', $orders));
        }
    }
}
