<?php

declare(strict_types=1);

namespace Phil\TranslationMemory\Check;

use NumberFormatter;
use Override;
use Phil\TranslationMemory\Check\Contract\Check;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationMemory\Text;
use ResourceBundle;

/**
 * The prices and percentages of a text: a target holds the amounts of its source, each with its currency or its percent
 * sign, whatever the order, the spaces and the separators of its language. A number with neither is left alone.
 *
 * A bare `$` agrees with any currency written with that sign, since a translation often adds or drops the country. A
 * conversion made on purpose is reported too: a reviewer decides, and `ignore-amounts` dismisses it.
 */
final readonly class Amounts implements Check
{
    public const string NAME = 'amounts';

    private const string NUMBER = '\d{1,3}(?:[\s\'’]\d{3})+(?!\d)(?:[.,]\d+)?|\d+(?:[.,]\d+)*';

    private const string DOLLARS = '(?:CA|US)\$|\$\s?(?:CA|US)\b';

    private const string PERCENT = '%(?![\w(])|(?i:per\s?cent|pour\scent|por\sciento|por\scento|per\scento|prozent)\b';

    /** The units written otherwise than by a code. */
    private const array UNITS = ['$' => '$', '€' => 'EUR', '£' => 'GBP', '¥' => 'JPY', 'CA$' => 'CAD', '$CA' => 'CAD', 'US$' => 'USD', '$US' => 'USD'];

    /** The currencies a bare `$` may stand for. */
    private const array DOLLAR_CODES = ['ARS', 'AUD', 'CAD', 'CLP', 'COP', 'HKD', 'MXN', 'NZD', 'SGD', 'TWD', 'USD'];

    #[Override]
    public function name(): string
    {
        return self::NAME;
    }

    #[Override]
    public function check(Checked $checked): array
    {
        $source = $this->amounts($checked->source, $checked->sourceLanguage);
        $target = $this->amounts($checked->target, $checked->targetLanguage);
        $lost = array_filter($source, fn (array $amount): bool => !$this->holds($target, $amount));
        $added = array_filter($target, fn (array $amount): bool => !$this->holds($source, $amount));

        if ([] === $lost && [] === $added) {
            return [];
        }

        return [new CheckIssue(self::NAME, \sprintf('The amounts differ: the source has %s, the target %s.', $this->describe($lost), $this->describe($added)))];
    }

    /**
     * @return list<array{string, string, string}> each amount as written, its number and its unit
     */
    private function amounts(string $html, LanguageTag $language): array
    {
        $before = self::DOLLARS.'|[$€£¥]|\b[A-Z]{3}';
        $after = self::PERCENT.'|'.self::DOLLARS.'|[$€£¥]|[A-Z]{3}\b|(?i:dollars?|euros?)\b';
        preg_match_all('/(?<![\p{L}\d.,])(?:(?<before>'.$before.')\s?)?(?<number>'.self::NUMBER.')(?:\s?(?<after>'.$after.'))?/u', Text::plain($html), $found, \PREG_SET_ORDER | \PREG_UNMATCHED_AS_NULL);
        $amounts = [];

        foreach ($found as $match) {
            $unit = $this->unit($match['after'] ?? '') ?? $this->unit($match['before'] ?? '');

            if (null !== $unit) {
                $amounts[] = [$match[0], $this->number($match['number'], $language), $unit];
            }
        }

        return $amounts;
    }

    private function unit(string $written): ?string
    {
        $unit = preg_replace('/\s/u', '', $written) ?? '';

        return self::UNITS[$unit] ?? match (true) {
            '' === $unit => null,
            1 === preg_match('/^[A-Z]{3}$/D', $unit) => $this->isCurrency($unit) ? $unit : null,
            str_starts_with(strtolower($unit), 'dollar') => '$',
            str_starts_with(strtolower($unit), 'euro') => 'EUR',
            default => '%',
        };
    }

    private function isCurrency(string $code): bool
    {
        $currencies = ResourceBundle::create('en', 'ICUDATA-curr')?->get('Currencies');

        return $currencies instanceof ResourceBundle && $currencies->get($code) instanceof ResourceBundle;
    }

    /**
     * The number with a point before its decimals and nothing between its thousands, the zeros that change nothing left
     * out: `1 250,50` is `1250.5`.
     */
    private function number(string $written, LanguageTag $language): string
    {
        $plain = preg_replace('/[\s\'’]/u', '', $written) ?? '';
        $last = max((int) strrpos($plain, '.'), (int) strrpos($plain, ','));

        if ($last > 0 && $this->isDecimal($plain, $last, $language)) {
            $decimals = rtrim(substr($plain, $last + 1), '0');
            $plain = substr($plain, 0, $last);
        }

        $whole = ltrim(strtr($plain, ['.' => '', ',' => '']), '0');

        return ('' === $whole ? '0' : $whole).('' === ($decimals ?? '') ? '' : '.'.$decimals);
    }

    /**
     * Whether the last separator comes before decimals: `1,250` holds thousands in English and decimals in French.
     */
    private function isDecimal(string $number, int $last, LanguageTag $language): bool
    {
        $separator = $number[$last];

        if (substr_count($number, $separator) > 1) {
            return false;
        }

        return 3 !== \strlen($number) - $last - 1
            || 1 === preg_match('/[.,].*[.,]/', $number)
            || $separator === new NumberFormatter($language->value, NumberFormatter::DECIMAL)->getSymbol(NumberFormatter::DECIMAL_SEPARATOR_SYMBOL);
    }

    /**
     * @param list<array{string, string, string}> $amounts
     * @param array{string, string, string}       $amount
     */
    private function holds(array $amounts, array $amount): bool
    {
        return array_any($amounts, static fn (array $other): bool => $other[1] === $amount[1] && (
            $other[2] === $amount[2]
            || ('$' === $other[2] && \in_array($amount[2], self::DOLLAR_CODES, true))
            || ('$' === $amount[2] && \in_array($other[2], self::DOLLAR_CODES, true))
        ));
    }

    /**
     * @param array<array{string, string, string}> $amounts
     */
    private function describe(array $amounts): string
    {
        return [] === $amounts ? 'none of its own' : implode(', ', array_map(static fn (string $amount): string => '“'.$amount.'”', array_unique(array_column($amounts, 0))));
    }
}
