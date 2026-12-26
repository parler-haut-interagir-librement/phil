<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Application;

use Phil\MenuBuilderUi\Domain\ValueObject\MenuOutline;

/**
 * A menu opened for editing: its outline, and the revision to give back when it is saved.
 */
final readonly class MenuDraft
{
    /**
     * @param bool $isStored     whether someone saved it; otherwise the outline is made from the default menu
     * @param bool $isUnreadable whether what was saved cannot be read, and saving will replace it
     */
    public function __construct(
        public StoredMenu $menu,
        public MenuOutline $outline,
        public int $revision,
        public bool $isStored,
        public bool $isUnreadable,
    ) {
    }
}
