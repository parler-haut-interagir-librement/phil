<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Infrastructure\Source;

use Override;
use Phil\LocaleBundle\Application\AccountPreference;
use Phil\LocaleBundle\Application\Contract\LocaleSource;
use Symfony\Component\HttpFoundation\Request;

/**
 * The language kept by the account signed in.
 */
final readonly class AccountSource implements LocaleSource
{
    public const string NAME = 'account';

    public function __construct(
        private AccountPreference $preference,
    ) {
    }

    #[Override]
    public function name(): string
    {
        return self::NAME;
    }

    #[Override]
    public function requested(Request $request): array
    {
        $locale = $this->preference->current();

        return null === $locale ? [] : [$locale];
    }

    #[Override]
    public function vary(): array
    {
        return ['Cookie', 'Authorization'];
    }

    #[Override]
    public function needsAuthentication(): bool
    {
        return true;
    }
}
