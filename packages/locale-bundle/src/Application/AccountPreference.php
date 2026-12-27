<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Application;

use Phil\LocaleBundle\Application\Contract\CurrentAccount;
use Phil\LocaleBundle\Domain\Model\AccountLocale;
use Phil\LocaleBundle\Domain\Repository\AccountLocaleRepository;
use Phil\LocaleDimensions\Locale;

/**
 * The language kept by the account of the request. A visitor without an account, an account whose identifier no row can
 * hold, or an application that stores no language, has none.
 */
final readonly class AccountPreference
{
    public function __construct(
        private ?CurrentAccount $current = null,
        private ?AccountLocaleRepository $locales = null,
    ) {
    }

    public function current(): ?string
    {
        $account = $this->account();

        return null === $account ? null : $this->locales?->localeOf($account);
    }

    /**
     * @return string|null the account that keeps the language now; null when none does
     */
    public function keep(Locale $locale): ?string
    {
        $account = $this->account();

        if (null !== $account) {
            $this->locales?->save($account, $locale);
        }

        return $account;
    }

    private function account(): ?string
    {
        // Without a store, the token is left alone: reading it would tie a page to the session for nothing.
        $account = $this->locales instanceof AccountLocaleRepository ? $this->current?->identifier() : null;

        return null === $account || '' === $account || \strlen($account) > AccountLocale::MAX_ACCOUNT_LENGTH ? null : $account;
    }
}
