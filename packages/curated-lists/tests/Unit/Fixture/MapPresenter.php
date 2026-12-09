<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Tests\Unit\Fixture;

use Phil\CuratedLists\Contract\ItemPresenterInterface;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ItemView;

/**
 * Shows the items it knows by key, and none other.
 */
final readonly class MapPresenter implements ItemPresenterInterface
{
    /**
     * @param array<string, ItemView> $views by item key
     */
    public function __construct(private array $views)
    {
    }

    public function present(ItemRef $item): ?ItemView
    {
        return $this->views[$item->key()] ?? null;
    }
}
