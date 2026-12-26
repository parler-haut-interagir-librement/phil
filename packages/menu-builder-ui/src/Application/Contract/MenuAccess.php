<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Application\Contract;

use Phil\MenuBuilderUi\Application\StoredMenu;

/**
 * Who may edit a menu. The pages ask it before they show or change anything.
 */
interface MenuAccess
{
    public function canEdit(StoredMenu $menu): bool;
}
