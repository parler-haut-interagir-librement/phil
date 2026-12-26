<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Domain\Exception;

use Override;
use RuntimeException;

/**
 * The menu was saved since the page was opened: saving would overwrite someone else's work.
 */
final class MenuConflict extends RuntimeException implements MenuBuilderException
{
    public static function on(string $menu): self
    {
        return new self(\sprintf('The menu "%s" was saved by someone else in the meantime.', $menu));
    }

    #[Override]
    public function translationKey(): string
    {
        return 'error.conflict';
    }

    #[Override]
    public function translationParameters(): array
    {
        return [];
    }
}
