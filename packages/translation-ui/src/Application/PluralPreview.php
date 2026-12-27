<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Application;

use IntlException;
use MessageFormatter;
use NumberFormatter;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Domain\ValueObject\PluralRow;
use Symfony\Component\Translation\IdentityTranslator;
use Throwable;

/**
 * What a plural message gives for numbers chosen to reach each form of a language, with those a translator forgets: zero,
 * a million, a decimal, and 1.0, which many languages do not count as 1.
 */
final readonly class PluralPreview
{
    private const array NUMBERS = ['0', '1', '1.0', '1.5', '2', '3', '5', '11', '21', '100', '1000000'];

    private const array CATEGORIES = ['zero', 'one', 'two', 'few', 'many', 'other'];

    /**
     * @param bool $icu whether the message is written in the format of ICU, or in Symfony's, whose forms are separated
     *                  by `|`
     *
     * @return list<PluralRow> none for a message without plural
     */
    public function rows(string $message, LanguageTag $language, bool $icu): array
    {
        $arguments = $icu ? IcuPluralText::arguments($message) : [];

        if ([] === $arguments && ($icu || !str_contains($message, '|') || !str_contains($message, '%count%'))) {
            return [];
        }

        $isOrdinal = $icu && IcuPluralText::isOrdinal($message);
        // Nothing is ranked "1.5th".
        $numbers = $isOrdinal ? array_values(array_filter(self::NUMBERS, static fn (string $number): bool => !str_contains($number, '.'))) : self::NUMBERS;

        return array_map(function (string $number) use ($message, $language, $arguments, $isOrdinal): PluralRow {
            $decimals = \strlen(explode('.', $number)[1] ?? '');

            return new PluralRow(
                $this->number($number, $decimals, $language),
                $this->category($number, $language, $isOrdinal),
                [] === $arguments ? $this->symfony($message, $number, $language) : $this->icu($message, $number, $decimals, $language, $arguments),
            );
        }, $numbers);
    }

    private function number(string $number, int $decimals, LanguageTag $language): string
    {
        $formatter = new NumberFormatter($language->value, NumberFormatter::DECIMAL);
        $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, $decimals);

        $written = $formatter->format((float) $number);

        return false === $written ? $number : $written;
    }

    /**
     * The form the rules of the language give a number, read from a message that names every form.
     */
    private function category(string $number, LanguageTag $language, bool $isOrdinal): ?string
    {
        // Written in the message, the number is counted with its decimals.
        $written = '{0, number,'.strtr($number, '123456789', '000000000').'}';
        $cases = implode(' ', array_map(static fn (string $category): string => $category.' {'.$category.' '.$written.'}', self::CATEGORIES));
        $formatted = $this->format('{0, '.($isOrdinal ? 'selectordinal' : 'plural').', '.$cases.'}', [(float) $number], $language);
        $category = explode(' ', $formatted ?? '')[0];

        return \in_array($category, self::CATEGORIES, true) ? $category : null;
    }

    /**
     * @param list<string> $arguments
     */
    private function icu(string $message, string $number, int $decimals, LanguageTag $language, array $arguments): ?string
    {
        return $this->format(0 === $decimals ? $message : IcuPluralText::withDecimals($message, $decimals), array_fill_keys($arguments, (float) $number), $language);
    }

    private function symfony(string $message, string $number, LanguageTag $language): ?string
    {
        try {
            return new IdentityTranslator()->trans($message, ['%count%' => $number], null, strtr($language->value, '-', '_'));
        } catch (Throwable) {
            // No form of the message is for this number.
            return null;
        }
    }

    /**
     * @param array<array-key, float> $values
     */
    private function format(string $pattern, array $values, LanguageTag $language): ?string
    {
        try {
            $formatted = new MessageFormatter($language->value, $pattern)->format($values);
        } catch (IntlException) {
            return null;
        }

        return false === $formatted ? null : $formatted;
    }
}
