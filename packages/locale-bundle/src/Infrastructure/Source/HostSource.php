<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Infrastructure\Source;

use Override;
use Phil\LocaleBundle\Application\Contract\LocaleSource;
use Phil\LocaleBundle\Application\ServedLocale;
use Phil\LocaleBundle\Application\SiteLocales;
use Symfony\Component\HttpFoundation\Request;

/**
 * The host of the request, on a site with a domain per language.
 */
final readonly class HostSource implements LocaleSource
{
    public const string NAME = 'host';

    public function __construct(
        private SiteLocales $locales,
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
        $served = $this->locales->onHost($request->getHost());

        return $served instanceof ServedLocale ? [$served->locale->value] : [];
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
