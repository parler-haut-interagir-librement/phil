<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Internal;

use Phil\WalletPasses\LocalizedText;

/**
 * The texts of a pass, and the `pass.strings` file of each of its languages.
 *
 * The key of a text is the text itself in its default language: a phone set to a language the pass does not have shows
 * that text, never a technical key. Wallet looks every text up, those of one language too: two texts written alike but
 * translated differently get two keys, the second ended by a space nobody sees.
 *
 * @internal
 */
final class StringsTable
{
    /** @var array<array-key, LocalizedText|string> PHP turns a key of digits into an integer */
    private array $texts = [];

    /**
     * The key to write in `pass.json` in place of the text.
     */
    public function key(LocalizedText|string $text): string
    {
        $key = \is_string($text) ? $text : $text->in($text->defaultLocale);

        while (isset($this->texts[$key]) && !$this->isSame($this->texts[$key], $text)) {
            $key .= ' ';
        }

        $this->texts[$key] = $text;

        return $key;
    }

    /**
     * Each file, by its path in the pass: the same keys in every language.
     *
     * @return array<string, string>
     */
    public function files(): array
    {
        $locales = [];

        foreach ($this->texts as $text) {
            if ($text instanceof LocalizedText) {
                $locales += $text->translations;
            }
        }

        $files = [];

        foreach (array_keys($locales) as $locale) {
            $lines = '';

            foreach ($this->texts as $key => $text) {
                $lines .= \sprintf("\"%s\" = \"%s\";\n", $this->escaped((string) $key), $this->escaped(\is_string($text) ? $text : $text->in($locale)));
            }

            // UTF-16 with its byte order mark, as Apple asks.
            $files[$locale.'.lproj/pass.strings'] = "\xFF\xFE".mb_convert_encoding($lines, 'UTF-16LE', 'UTF-8');
        }

        return $files;
    }

    private function isSame(LocalizedText|string $one, LocalizedText|string $other): bool
    {
        if (\is_string($one) || \is_string($other)) {
            return $one === $other;
        }

        return $one->defaultLocale === $other->defaultLocale && $one->translations === $other->translations;
    }

    private function escaped(string $text): string
    {
        return strtr($text, ['\\' => '\\\\', '"' => '\\"', "\n" => '\\n', "\t" => '\\t']);
    }
}
