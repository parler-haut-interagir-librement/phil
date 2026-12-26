<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Tests\Unit\Fixture;

use Override;
use Phil\CuratedLists\Contract\ItemPresenterInterface;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ItemView;

/**
 * A presenter that shows every item under its identifier in capitals, with a page of its own, but those it hides.
 */
final class Items implements ItemPresenterInterface
{
    /**
     * @param list<string>             $hidden
     * @param array<array-key, string> $labels   the labels that are not the identifier in capitals
     * @param list<string>             $unlinked the items without a page
     */
    public function __construct(
        public array $hidden = [],
        private readonly array $labels = [],
        private readonly array $unlinked = [],
    ) {
    }

    #[Override]
    public function present(ItemRef $item): ?ItemView
    {
        if (\in_array($item->id, $this->hidden, true)) {
            return null;
        }

        return new ItemView($this->labels[$item->id] ?? strtoupper($item->id), \in_array($item->id, $this->unlinked, true) ? null : 'https://example.com/games/'.rawurlencode($item->id));
    }
}
