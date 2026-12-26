<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Domain\Exception;

use Throwable;

/**
 * What the package refuses, with a message to translate in the domain `phil_menu_builder_ui`.
 */
interface MenuBuilderException extends Throwable
{
    public function translationKey(): string;

    /**
     * @return array<string, string>
     */
    public function translationParameters(): array;
}
