<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Domain\Repository;

use Phil\LocaleDimensions\Locale;

/**
 * The language each account chose. An application that keeps it on its own user entity implements this port instead of
 * using the bundle's table.
 */
interface AccountLocaleRepository
{
    /**
     * @return string|null the locale or the language tag kept, whether or not the site still serves it
     */
    public function localeOf(string $account): ?string;

    public function save(string $account, Locale $locale): void;

    /**
     * Removes what is kept of the account; nothing happens when nothing is.
     */
    public function forget(string $account): void;
}
