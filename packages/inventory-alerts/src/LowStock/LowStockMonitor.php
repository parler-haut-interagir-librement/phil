<?php

declare(strict_types=1);

namespace Phil\InventoryAlerts\LowStock;

use Phil\InventoryAlerts\Contract\LowStockStateStore;
use Phil\InventoryAlerts\Contract\LowStockThresholds;
use Phil\InventoryAlerts\Contract\StaffNotifier;
use Phil\InventoryAlerts\Contract\StockLevelSource;
use Phil\InventoryAlerts\Exception\InvalidInput;
use Phil\InventoryAlerts\Internal\Check;
use Phil\InventoryAlerts\Stock\StockLevel;
use Phil\InventoryAlerts\Stock\StockMovement;
use Throwable;

/**
 * Reads the stock after movements and tells the staff of each location which SKUs became low or ran out there. A
 * SKU is told again only when its situation changes — from low to out, or low again after it rose above its
 * threshold. It keeps no state of its own.
 */
final readonly class LowStockMonitor
{
    public const int MAX_MOVEMENTS = 10_000;

    public function __construct(
        private StockLevelSource $stock,
        private LowStockThresholds $thresholds,
        private LowStockStateStore $states,
        private StaffNotifier $notifier,
    ) {
    }

    /**
     * Checks the SKUs and locations of the movements, and notifies one digest per location with something new. Each
     * situation is changed in the store before its digest is sent, so that of two requests at once a single one tells it;
     * it is changed back when the notifier fails.
     *
     * @param iterable<StockMovement> $movements at most 10,000; of several movements of a SKU at a location, the last
     *                                           one names the alert, at the place of the first
     *
     * @return list<LowStockDigest> the digests sent, by location in the order of their first alert
     */
    public function record(iterable $movements): array
    {
        $latest = [];
        $count = 0;

        foreach ($movements as $movement) {
            if (++$count > self::MAX_MOVEMENTS) {
                throw InvalidInput::because('list of movements', 'must have at most 10,000 movements');
            }

            $latest[$movement->sku."\0".$movement->location] = $movement;
        }

        $changes = [];

        foreach ($latest as $movement) {
            $change = $this->check($movement);

            if (null !== $change) {
                $changes[$movement->location][] = $change;
            }
        }

        $digests = [];

        foreach ($changes as $locationChanges) {
            $digest = $this->tell($locationChanges);

            if ($digest instanceof LowStockDigest) {
                $digests[] = $digest;
            }
        }

        return $digests;
    }

    /**
     * Sends the alerts of a location that no other request is telling.
     *
     * @param non-empty-list<array{LowStockAlert, ?LowStockSituation}> $changes each alert, with the situation last told
     */
    private function tell(array $changes): ?LowStockDigest
    {
        $won = [];

        try {
            foreach ($changes as $change) {
                $change = $this->win($change);

                if (null !== $change) {
                    $won[] = $change;
                }
            }

            if ([] === $won) {
                return null;
            }

            $digest = new LowStockDigest($won[0][0]->location, array_map(static fn (array $change): LowStockAlert => $change[0], $won));
            $this->notifier->notify($digest);

            return $digest;
        } catch (Throwable $throwable) {
            foreach ($won as [$alert, $told]) {
                $this->states->change($alert->sku, $alert->location, $alert->situation, $told);
            }

            throw $throwable;
        }
    }

    /**
     * Takes a change for this request. Another one that changed the situation meanwhile may have read an older stock:
     * the stock is read once more before the change is left to it.
     *
     * @param array{LowStockAlert, ?LowStockSituation} $change
     *
     * @return array{LowStockAlert, ?LowStockSituation}|null
     */
    private function win(array $change): ?array
    {
        if ($this->take($change)) {
            return $change;
        }

        $change = $this->check($change[0]->movement);

        return null !== $change && $this->take($change) ? $change : null;
    }

    /**
     * @param array{LowStockAlert, ?LowStockSituation} $change
     */
    private function take(array $change): bool
    {
        [$alert, $told] = $change;

        return $this->states->change($alert->sku, $alert->location, $told, $alert->situation);
    }

    /**
     * @return array{LowStockAlert, ?LowStockSituation}|null the alert to send, with the situation last told
     */
    private function check(StockMovement $movement): ?array
    {
        $threshold = $this->thresholds->threshold($movement->sku, $movement->location);

        if (null === $threshold) {
            return null;
        }

        Check::units('low-stock threshold', $threshold);

        $level = $this->stock->level($movement->sku, $movement->location) ?? StockLevel::empty($movement->sku, $movement->location);
        $available = $level->available();
        $situation = LowStockSituation::of($available, $threshold);
        $told = $this->states->situation($movement->sku, $movement->location);

        if (!$situation instanceof LowStockSituation) {
            if ($told instanceof LowStockSituation) {
                $this->states->change($movement->sku, $movement->location, $told, null);
            }

            return null;
        }

        if ($situation === $told) {
            return null;
        }

        return [new LowStockAlert($movement->sku, $movement->location, $situation, $available, $threshold, $movement), $told];
    }
}
