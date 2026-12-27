<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Infrastructure\Source;

use Override;
use Phil\LocaleBundle\Application\Contract\LocaleSource;
use Phil\LocaleBundle\Infrastructure\Http\ChoiceCookie;
use Symfony\Component\HttpFoundation\Request;

/**
 * The language chosen in this browser, kept in a cookie.
 */
final readonly class ChoiceSource implements LocaleSource
{
    public const string NAME = 'choice';

    public function __construct(
        private ChoiceCookie $cookie,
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
        $locale = $this->cookie->read($request);

        return null === $locale ? [] : [$locale];
    }

    #[Override]
    public function vary(): array
    {
        return ['Cookie'];
    }

    #[Override]
    public function needsAuthentication(): bool
    {
        return false;
    }
}
