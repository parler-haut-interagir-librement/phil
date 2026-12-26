<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Application\Event;

use Phil\MenuBuilderUi\Domain\ValueObject\MenuOutline;

/**
 * A menu was saved: the public sees it from now on. Dispatched after the transaction; clear here the pages kept in a
 * cache, or note in an audit trail who saved.
 */
final readonly class MenuSaved
{
    public function __construct(
        public string $menu,
        public int $revision,
        public MenuOutline $outline,
    ) {
    }
}
