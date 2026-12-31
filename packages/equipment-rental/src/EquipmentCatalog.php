<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

use Closure;
use Phil\EquipmentRental\Contract\Accessories;
use Phil\EquipmentRental\Contract\Equipments;
use Phil\EquipmentRental\Contract\Kits;
use Phil\EquipmentRental\Contract\Rentals;
use Phil\EquipmentRental\Exception\InvalidRental;
use Phil\EquipmentRental\Exception\UnknownRental;
use Phil\Stockroom\Contract\StockReader;
use Phil\Stockroom\Item;

/**
 * What the application offers: its equipments, its kits, and the accessories that go with the resources booked
 * elsewhere. Going through it rather than the stores keeps each piece offered once and every name known.
 */
final readonly class EquipmentCatalog
{
    /** The most accessories of one resource. */
    public const int MAX_ACCESSORIES = 100;

    public function __construct(
        private Equipments $equipments,
        private Kits $kits,
        private Accessories $accessories,
        private Rentals $rentals,
        private StockReader $stock,
    ) {
    }

    /**
     * Adds an equipment, or replaces the one of its identifier whole, its pieces set aside included: carry them over from
     * `equipment()`, or the ones waiting for a repair are offered again. `change()` does it under the lock.
     *
     * @throws UnknownRental when the stockroom does not have one of its items
     * @throws InvalidRental when one of its items belongs to another equipment
     */
    public function save(Equipment $equipment): void
    {
        $this->rentals->exclusively([$equipment->id], function () use ($equipment): void {
            $this->keep($equipment);
        });
    }

    /**
     * Changes an equipment from what it is once locked, so that a piece set aside by a return in the meantime stays so.
     *
     * @param Closure(Equipment): Equipment $change
     *
     * @throws UnknownRental when it does not exist, or the stockroom does not have one of its items
     * @throws InvalidRental when its identifier changes, or one of its items belongs to another equipment
     */
    public function change(string $id, Closure $change): Equipment
    {
        return $this->rentals->exclusively([$id], function () use ($id, $change): Equipment {
            $equipment = $change($this->equipment($id));

            if ($equipment->id !== $id) {
                throw InvalidRental::because('An equipment keeps its identifier.');
            }

            $this->keep($equipment);

            return $equipment;
        });
    }

    /**
     * @throws UnknownRental when it does not exist
     */
    public function equipment(string $id): Equipment
    {
        return $this->equipments->get($id) ?? throw UnknownRental::equipment();
    }

    /**
     * Sets how many pieces of an equipment stay in the stockroom, not offered.
     *
     * @throws UnknownRental when the equipment does not exist
     * @throws InvalidRental when the number is out of bounds
     */
    public function setAside(string $id, int $pieces): Equipment
    {
        return $this->rentals->exclusively([$id], fn (): Equipment => $this->aside($id, $pieces));
    }

    /**
     * Offers again pieces set aside, once they are repaired. A unit followed on its own is repaired in the stockroom,
     * by `Stockroom::setCondition()`.
     *
     * @throws UnknownRental when the equipment does not exist
     * @throws InvalidRental when fewer pieces are set aside
     */
    public function repaired(string $id, int $pieces = 1): Equipment
    {
        Field::quantity($pieces);

        return $this->rentals->exclusively([$id], fn (): Equipment => $this->aside($id, $this->equipment($id)->setAside - $pieces));
    }

    /**
     * Adds a kit, or replaces the one of its identifier.
     *
     * @throws UnknownRental when one of its equipments does not exist
     */
    public function saveKit(Kit $kit): void
    {
        foreach ($kit->parts->lines as $part) {
            $this->equipment($part->equipment);
        }

        $this->kits->save($kit);
    }

    /**
     * @throws UnknownRental when it does not exist
     */
    public function kit(string $id): Kit
    {
        return $this->kits->get($id) ?? throw UnknownRental::kit();
    }

    /**
     * Gives a resource booked elsewhere — a room, a table — its accessories, in place of those it had.
     *
     * @param list<Accessory> $accessories
     *
     * @throws UnknownRental when an equipment does not exist
     * @throws InvalidRental when the resource is not an identifier, an equipment comes twice, or there are too many
     */
    public function attach(string $resource, array $accessories): void
    {
        Field::identifier($resource, 'identifier of a resource');

        foreach ($accessories as $accessory) {
            $this->equipment($accessory->equipment);
        }

        $equipments = array_unique(array_map(static fn (Accessory $accessory): string => $accessory->equipment, $accessories));

        if (\count($equipments) !== \count($accessories) || \count($accessories) > self::MAX_ACCESSORIES) {
            throw InvalidRental::because(\sprintf('A resource has at most %d accessories, each equipment once.', self::MAX_ACCESSORIES));
        }

        $this->accessories->save($resource, $accessories);
    }

    /**
     * @return list<Accessory>
     */
    public function accessoriesOf(string $resource): array
    {
        return $this->accessories->of($resource);
    }

    private function keep(Equipment $equipment): void
    {
        foreach ($equipment->items as $item) {
            if (!$this->stock->item($item) instanceof Item) {
                throw UnknownRental::item();
            }

            if (($this->equipments->ofItem($item)->id ?? $equipment->id) !== $equipment->id) {
                throw InvalidRental::because(\sprintf('The item "%s" belongs to another equipment: a piece is offered once.', $item));
            }
        }

        $this->equipments->save($equipment);
    }

    private function aside(string $id, int $pieces): Equipment
    {
        $equipment = $this->equipment($id)->withSetAside($pieces);
        $this->equipments->save($equipment);

        return $equipment;
    }
}
