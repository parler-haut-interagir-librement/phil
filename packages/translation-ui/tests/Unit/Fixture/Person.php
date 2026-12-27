<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit\Fixture;

use Override;
use Phil\TranslationBundle\Application\Contract\Translators;

/**
 * Who is at the keyboard.
 */
final class Person implements Translators
{
    public ?string $name = 'ada';

    #[Override]
    public function current(): ?string
    {
        return $this->name;
    }

    #[Override]
    public function credit(string $translator): string
    {
        return $translator;
    }
}
