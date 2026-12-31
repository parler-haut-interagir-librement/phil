<?php

declare(strict_types=1);

namespace Phil\WalletPasses;

use Phil\WalletPasses\Exception\PassRefused;
use Phil\WalletPasses\Internal\Text;

/**
 * A text in one or more languages, one of them the default: the one a reader of another language gets.
 */
final readonly class LocalizedText
{
    public const int MAX_LANGUAGES = 10;

    /** A language, with a script or a region when they matter: `fr`, `fr-CA`, `zh-Hans`. It also names a directory. */
    private const string LOCALE = '/^[a-z]{2,3}(?:-[A-Z][a-z]{3})?(?:-(?:[A-Z]{2}|[0-9]{3}))?$/D';

    /**
     * @param non-empty-array<string, string> $translations
     */
    private function __construct(
        public string $defaultLocale,
        public array $translations,
    ) {
    }

    /**
     * @param array<string, string> $translations each text by its language, the default one among them
     *
     * @throws PassRefused when the default language is missing, or a language or a text is refused
     */
    public static function of(string $defaultLocale, array $translations): self
    {
        if (!isset($translations[$defaultLocale])) {
            throw PassRefused::because('A localized text has a text in its default language.');
        }

        if (\count($translations) > self::MAX_LANGUAGES) {
            throw PassRefused::because(\sprintf('A localized text has at most %d languages.', self::MAX_LANGUAGES));
        }

        $checked = [];

        foreach ($translations as $locale => $text) {
            if (1 !== preg_match(self::LOCALE, $locale)) {
                throw PassRefused::because('A language is written as "fr", "fr-CA" or "zh-Hans".');
            }

            $checked[$locale] = Text::block($text, 'A localized text');
        }

        return new self($defaultLocale, $checked);
    }

    /**
     * The text in a language; without it, in the same language of no region, then in the default one.
     */
    public function in(string $locale): string
    {
        return $this->translations[$locale] ?? $this->translations[explode('-', $locale)[0]] ?? $this->translations[$this->defaultLocale];
    }
}
