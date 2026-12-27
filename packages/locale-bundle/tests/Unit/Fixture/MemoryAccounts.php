<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Tests\Unit\Fixture;

use Override;
use Phil\LocaleBundle\Application\Contract\CurrentAccount;
use Phil\LocaleBundle\Domain\Repository\AccountLocaleRepository;
use Phil\LocaleDimensions\Locale;

/**
 * The account of the request and the languages kept, in memory.
 */
final class MemoryAccounts implements AccountLocaleRepository, CurrentAccount
{
    /**
     * @param array<string, string> $kept
     */
    public function __construct(
        public ?string $current = null,
        public array $kept = [],
    ) {
    }

    #[Override]
    public function identifier(): ?string
    {
        return $this->current;
    }

    #[Override]
    public function localeOf(string $account): ?string
    {
        return $this->kept[$account] ?? null;
    }

    #[Override]
    public function save(string $account, Locale $locale): void
    {
        $this->kept[$account] = $locale->value;
    }

    #[Override]
    public function forget(string $account): void
    {
        unset($this->kept[$account]);
    }
}
