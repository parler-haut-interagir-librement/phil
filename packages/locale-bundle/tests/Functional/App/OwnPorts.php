<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Tests\Functional\App;

use Override;
use Phil\LocaleBundle\Application\Contract\CurrentAccount;
use Phil\LocaleBundle\Domain\Repository\AccountLocaleRepository;
use Phil\LocaleDimensions\Locale;

/**
 * An application that names its account and keeps its language itself.
 */
final class OwnPorts implements AccountLocaleRepository, CurrentAccount
{
    /** @var array<string, string> */
    public array $kept = ['member-1' => 'en'];

    #[Override]
    public function identifier(): string
    {
        return 'member-1';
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
