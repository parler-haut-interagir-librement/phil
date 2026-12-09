<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Application;

use Symfony\Contracts\Translation\LocaleAwareInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The texts of the bundle, from the domain `phil_timeline` of the translator, or, when the application has no
 * translator, from the bundle's own catalog of the locale's language, English when the bundle has none.
 */
final readonly class Texts
{
    public const string DOMAIN = 'phil_timeline';

    private const array LANGUAGES = ['en', 'fr'];

    public function __construct(private ?TranslatorInterface $translator = null)
    {
    }

    /**
     * @param array<string, string|int> $parameters the values of the placeholders, `%name%` keys
     */
    public function text(string $key, array $parameters = [], ?string $locale = null): string
    {
        if ($this->translator instanceof TranslatorInterface) {
            return $this->translator->trans($key, $parameters, self::DOMAIN, $locale);
        }

        return strtr($this->catalog($this->locale($locale))[$key] ?? $key, $parameters);
    }

    /**
     * The locale asked, else the translator's, else English.
     */
    public function locale(?string $locale = null): string
    {
        if (null !== $locale) {
            return $locale;
        }

        return $this->translator instanceof LocaleAwareInterface ? $this->translator->getLocale() : 'en';
    }

    /**
     * @return array<string, string>
     */
    private function catalog(string $locale): array
    {
        $language = strtolower(substr($locale, 0, 2));
        $language = \in_array($language, self::LANGUAGES, true) ? $language : 'en';

        /** @var array<string, string> $catalog */
        $catalog = require \dirname(__DIR__, 2).'/translations/phil_timeline.'.$language.'.php';

        return $catalog;
    }
}
