<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Functional\App;

use Override;
use Phil\MenuBuilderUi\Application\Contract\MenuAccess;
use Phil\MenuBuilderUi\Application\StoredMenu;

/**
 * Lets the browser suite in without a password.
 */
final readonly class OpenMenuAccess implements MenuAccess
{
    #[Override]
    public function canEdit(StoredMenu $menu): bool
    {
        return true;
    }
}
