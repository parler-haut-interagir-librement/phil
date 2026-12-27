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
        $parents = [];

        foreach ($package->items() as $item) {
            $parent = self::parentOf($item, $package, $models);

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

    private static function parentOf(Item $item, TransferPackage $package, ContentModels $models): ?ItemRef
    {
        $field = $models->for($item->ref->kind)->parent;
        $value = null === $field ? null : $item->fields[$field] ?? null;

        if (!\is_string($value) && !\is_int($value)) {
            return null;
        }

        foreach ([(string) $value, $item->ref->kind.':'.$value] as $key) {
            if (1 === preg_match('/^[a-z][a-z0-9_-]{0,31}:\P{C}{1,191}$/Du', $key) && '' !== trim(explode(':', $key, 2)[1]) && \strlen(explode(':', $key, 2)[1]) <= 191) {
                $found = $package->item(ItemRef::fromKey($key));

                if ($found instanceof Item) {
                    return $found->ref;
                }
            }
        }

        return null;
    }

    /**
     * Each item climbs to its first ancestor already settled; one met again on the same climb closes a cycle.
     *
     * @param array<string, string> $parents
     *
     * @return array<string, true>
     */
    private static function cyclic(array $parents): array
    {
        $settled = [];
        $cyclic = [];

        foreach (array_keys($parents) as $start) {
            $climb = [];
            $key = $start;

            while (isset($parents[$key]) && !isset($settled[$key])) {
                $settled[$key] = true;
                $climb[$key] = \count($climb);
                $key = $parents[$key];
            }

            if (isset($climb[$key])) {
                foreach (\array_slice($climb, $climb[$key], null, true) as $member => $position) {
                    $cyclic[$member] = true;
                }
            }
        }

        return $cyclic;
    }
}
