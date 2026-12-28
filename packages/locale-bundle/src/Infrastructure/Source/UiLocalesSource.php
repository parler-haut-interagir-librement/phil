<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Infrastructure\Source;

use Override;
use Phil\LocaleBundle\Application\Contract\LocaleSource;
use Symfony\Component\HttpFoundation\Request;

/**
 * The `ui_locales` parameter of the address, with which an OpenID Connect client asks for the language of the sign-in
 * page: language tags separated by spaces, the preferred one first.
 */
final readonly class UiLocalesSource implements LocaleSource
{
    public const string NAME = 'ui_locales';

    private const int MAX_LENGTH = 256;

    #[Override]
    public function name(): string
    {
        return self::NAME;
    }

    #[Override]
    public function requested(Request $request): array
    {
        $value = $request->query->all()[self::NAME] ?? null;

        if (!\is_string($value) || \strlen($value) > self::MAX_LENGTH) {
            return [];
        }

        return array_values(array_filter(explode(' ', $value), static fn (string $tag): bool => '' !== $tag));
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
