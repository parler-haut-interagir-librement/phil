<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Domain\Repository;

use DateTimeImmutable;
use Phil\MenuBuilderUi\Domain\Exception\MenuConflict;
use Phil\MenuBuilderUi\Domain\Model\StoredOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\MenuOutline;

/**
 * Keeps the outlines of the menus.
 */
interface OutlineRepository
{
    public function find(string $menu): ?StoredOutline;

    /**
     * Writes an outline, `null` for the default menu, over the revision it was made from: 0 when nothing was stored.
     * The check and the write are one operation.
     *
     * @return int the new revision
     *
     * @throws MenuConflict when the menu is no longer at that revision; nothing is written
     */
    public function write(string $menu, ?MenuOutline $outline, int $revision, DateTimeImmutable $at): int;
}
