<?php

declare(strict_types=1);

namespace Phil\ContentArchive;

use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\TransferPackage;

/**
 * The items of a package under their parents, in the order of the package. An item whose parent the package does not
 * hold is at the top, and so is each item of a cycle, without the items of the cycle under it.
 */
final readonly class ContentTree
{
    /**
     * @param list<ItemRef>                $roots
     * @param array<string, list<ItemRef>> $children by the key of the parent
     * @param array<string, ItemRef>       $cyclic   the items that are their own ancestors, by key
     */
    private function __construct(
        public array $roots,
        private array $children,
        public array $cyclic,
    ) {
    }

    public static function of(TransferPackage $package, ContentModels $models): self
    {
        $refs = [];

        foreach ($package->items() as $item) {
            $refs[$item->ref->key()] = $item->ref;
        }

        $parents = [];

        foreach ($package->items() as $item) {
            $parent = self::parentOf($item, $refs, $models);

            if ($parent instanceof ItemRef) {
                $parents[$item->ref->key()] = $parent->key();
            }
        }

        $cyclic = self::cyclic($parents);
        $roots = [];
        $children = [];
        $named = [];

        foreach ($package->items() as $item) {
            $key = $item->ref->key();

            if (isset($cyclic[$key])) {
                $named[$key] = $item->ref;
            }

            if (isset($parents[$key]) && !isset($cyclic[$key])) {
                $children[$parents[$key]][] = $item->ref;
            } else {
                $roots[] = $item->ref;
            }
        }

        return new self($roots, $children, $named);
    }

    /**
     * @return list<ItemRef>
     */
    public function childrenOf(ItemRef $ref): array
    {
        return $this->children[$ref->key()] ?? [];
    }

    /**
     * @param array<string, ItemRef> $refs the items of the package, by key
     */
    private static function parentOf(Item $item, array $refs, ContentModels $models): ?ItemRef
    {
        $field = $models->for($item->ref->kind)->parent;
        $value = null === $field ? null : $item->fields[$field] ?? null;

        if (!\is_string($value) && !\is_int($value)) {
            return null;
        }

        return $refs[$value] ?? $refs[$item->ref->kind.':'.$value] ?? null;
    }

    /**
     * Takes away the items nobody has for a parent, then their parents left alone, and so on: what stays is in a cycle.
     *
     * @param array<string, string> $parents
     *
     * @return array<string, string> the parents of the items of the cycles
     */
    private static function cyclic(array $parents): array
    {
        $children = array_count_values($parents);

        foreach (array_keys($parents) as $key) {
            while (isset($parents[$key]) && 0 === ($children[$key] ?? 0)) {
                $parent = $parents[$key];
                unset($parents[$key]);
                --$children[$parent];
                $key = $parent;
            }
        }

        return $parents;
    }
}
