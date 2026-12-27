<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Application\Contract;

/**
 * Whether the page being drawn shows a person which of its texts can be translated.
 */
interface PageMode
{
    public function isOn(): bool;
}
