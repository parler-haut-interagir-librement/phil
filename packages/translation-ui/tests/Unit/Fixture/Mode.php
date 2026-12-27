<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit\Fixture;

use Override;
use Phil\TranslationUi\Application\Contract\PageMode;

/**
 * The page mode, on unless told otherwise. It counts how often it is asked.
 */
final class Mode implements PageMode
{
    public bool $isOn = true;

    public int $asked = 0;

    #[Override]
    public function isOn(): bool
    {
        ++$this->asked;

        return $this->isOn;
    }
}
