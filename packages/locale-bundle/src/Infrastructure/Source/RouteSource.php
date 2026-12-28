<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Infrastructure\Source;

use Override;
use Phil\LocaleBundle\Application\Contract\LocaleSource;
use Symfony\Component\HttpFoundation\Request;

/**
 * The `_locale` of the route: `/fr/about`, or a localized route.
 */
final readonly class RouteSource implements LocaleSource
{
    public const string NAME = 'route';

    #[Override]
    public function name(): string
    {
        return self::NAME;
    }

    #[Override]
    public function requested(Request $request): array
    {
        $locale = $request->attributes->get('_locale');

        return \is_string($locale) ? [$locale] : [];
    }

    #[Override]
    public function vary(): array
    {
        return [];
    }

    #[Override]
    public function needsAuthentication(): bool
    {
        return false;
    }
}
