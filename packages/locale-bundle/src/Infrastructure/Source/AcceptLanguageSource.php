<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Infrastructure\Source;

use Override;
use Phil\LocaleBundle\Application\Contract\LocaleSource;
use Phil\LocaleBundle\Application\LocaleResolver;
use Symfony\Component\HttpFoundation\Request;

/**
 * The languages the browser asks for, by preference.
 */
final readonly class AcceptLanguageSource implements LocaleSource
{
    public const string NAME = LocaleResolver::ACCEPT_LANGUAGE;

    #[Override]
    public function name(): string
    {
        return self::NAME;
    }

    #[Override]
    public function requested(Request $request): array
    {
        return array_values($request->getLanguages());
    }

    #[Override]
    public function vary(): array
    {
        return ['Accept-Language'];
    }

    #[Override]
    public function needsAuthentication(): bool
    {
        return false;
    }
}
