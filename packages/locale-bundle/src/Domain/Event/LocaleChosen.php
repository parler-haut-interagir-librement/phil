<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Domain\Event;

use Phil\LocaleDimensions\Locale;

/**
 * A visitor chose a language with the switcher, and the choice was kept.
 */
final readonly class LocaleChosen
{
    /**
     * @param string|null $account the account that keeps the choice, null for a visitor whose browser alone does
     */
    public function __construct(
        public Locale $locale,
        public ?string $account,
    ) {
    }
}
