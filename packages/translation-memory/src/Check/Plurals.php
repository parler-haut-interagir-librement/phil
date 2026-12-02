<?php

declare(strict_types=1);

namespace Phil\TranslationMemory\Check;

use Override;
use Phil\TranslationMemory\Check\Contract\Check;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationMemory\Text;

/**
 * The plural forms of ICU messages: when a source holds `{count, plural, …}`, its target holds a plural argument of
 * the same name with the categories its language needs for whole numbers — `one` and `other` in French, `one`,
 * `few`, `many` and `other` in Polish —, and braces that balance.
 *
 * The categories come from the plural rules of ICU, probed with whole numbers: those of 0 to 199, where every rule on
 * the last two digits shows, are needed; those that only powers of ten up to 10^15 reach, such as `many` for a million
 * in French, Spanish, Italian, Portuguese and Catalan, are accepted and never required. `other` is always needed, as
 * ICU asks of every plural. Explicit cases such as `=0` are welcome and never required.
 */
final readonly class Plurals implements Check
{
    public const string NAME = 'plurals';

    #[Override]
    public function name(): string
    {
        return self::NAME;
    }

    #[Override]
    public function check(Checked $checked): array
    {
        [$plurals] = IcuPlurals::read(Text::plain($checked->source));

        if ([] === $plurals) {
            return [];
        }

        [$found, $balanced] = IcuPlurals::read(Text::plain($checked->target));

        if (!$balanced) {
            return [new CheckIssue(self::NAME, 'The braces of the target do not balance.')];
        }

        $byName = [];

        foreach ($found as [$name, $selectors]) {
            $byName[$name] = [...$byName[$name] ?? [], ...$selectors];
        }

        $needed = self::categories($checked->targetLanguage);
        $issues = [];

        foreach (array_unique(array_column($plurals, 0)) as $name) {
            if (!isset($byName[$name])) {
                $issues[] = new CheckIssue(self::NAME, \sprintf('The target has no plural for “%s”.', $name));

                continue;
            }

            $missing = array_diff($needed, $byName[$name]);

            if ([] !== $missing) {
                $issues[] = new CheckIssue(self::NAME, \sprintf('The plural of “%s” lacks the forms %s.', $name, implode(', ', $missing)));
            }
        }

        return $issues;
    }

    /**
     * The categories a language needs for whole numbers: those a number from 0 to 199 takes, and `other`.
     *
     * @return non-empty-list<string>
     */
    public static function categories(LanguageTag $language): array
    {
        return PluralRules::of($language)[0];
    }

    /**
     * The categories a language accepts for whole numbers: those it needs, and those only large numbers take, such as
     * `many` for a million in French.
     *
     * @return non-empty-list<string>
     */
    public static function accepted(LanguageTag $language): array
    {
        return PluralRules::of($language)[1];
    }
}
