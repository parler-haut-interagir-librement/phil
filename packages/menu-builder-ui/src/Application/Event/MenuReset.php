<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Application\Event;

/**
 * A menu was put back to its default. Dispatched after the transaction, for the same uses as `MenuSaved`.
 */
final readonly class MenuReset
{
    public function __construct(
        public string $menu,
        public int $revision,
    ) {
    }
}
