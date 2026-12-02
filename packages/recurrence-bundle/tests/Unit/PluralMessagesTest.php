<?php

declare(strict_types=1);

namespace Phil\RecurrenceBundle\Tests\Unit;

use Phil\RecurrenceBundle\Tests\Unit\Fixtures\Translations;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The counts and the places of the ICU catalogue `phil_recurrence+intl-icu`: one, the first place and a far place
 * find their form in English and in French.
 */
#[CoversNothing]
final class PluralMessagesTest extends TestCase
{
    private const string CATALOGUES = __DIR__.'/../../translations';

    private const string DOMAIN = 'phil_recurrence+intl-icu';

    /**
     * @return iterable<string, array{string, string, array<string, int|string>, list<string>}>
     */
    public static function places(): iterable
    {
        yield 'en, recurrence.nth_day' => ['en', 'recurrence.nth_day', ['day' => 'Monday', 'from_end' => 'no'], ['the first Monday', 'the 21st Monday']];
        yield 'en, recurrence.nth_day from the end' => ['en', 'recurrence.nth_day', ['day' => 'Monday', 'from_end' => 'yes'], ['the last Monday', 'the 21st Monday from the end']];
        yield 'en, recurrence.month_day' => ['en', 'recurrence.month_day', [], ['the 1st', 'the 21st']];
        yield 'en, recurrence.month_day_from_end' => ['en', 'recurrence.month_day_from_end', [], ['the last day', 'the 21st day from the end']];
        yield 'en, recurrence.set_position' => ['en', 'recurrence.set_position', ['from_end' => 'no'], ['the first', 'the 21st']];
        yield 'en, recurrence.set_position from the end' => ['en', 'recurrence.set_position', ['from_end' => 'yes'], ['the last', 'the 21st from the end']];
        yield 'fr, recurrence.nth_day' => ['fr', 'recurrence.nth_day', ['day' => 'lundi', 'from_end' => 'no'], ['le premier lundi', 'le 21e lundi']];
        yield 'fr, recurrence.nth_day from the end' => ['fr', 'recurrence.nth_day', ['day' => 'lundi', 'from_end' => 'yes'], ['le dernier lundi', 'le 21e lundi en partant de la fin']];
        yield 'fr, recurrence.month_day' => ['fr', 'recurrence.month_day', [], ['le 1er', 'le 21']];
        yield 'fr, recurrence.month_day_from_end' => ['fr', 'recurrence.month_day_from_end', [], ['le dernier jour', 'le 21e jour en partant de la fin']];
        yield 'fr, recurrence.set_position' => ['fr', 'recurrence.set_position', ['from_end' => 'no'], ['le premier', 'le 21e']];
        yield 'fr, recurrence.set_position from the end' => ['fr', 'recurrence.set_position', ['from_end' => 'yes'], ['le dernier', 'le 21e en partant de la fin']];
    }

    /**
     * @param array<string, int|string> $parameters
     * @param list<string>              $expected   the label for the places 1 and 21
     */
    #[DataProvider('places')]
    public function testEveryPlaceFindsItsForm(string $locale, string $key, array $parameters, array $expected): void
    {
        $translator = Translations::translator();
        $labels = array_map(static fn (int $n): string => $translator->trans($key, ['n' => $n] + $parameters, self::DOMAIN, $locale), [1, 21]);

        self::assertSame($expected, $labels);
    }

    /**
     * Each plural and each ordinal names the category one, which English and French need for whole numbers: an exact
     * =1 keeps its own text, and one gives the form the plural rules of the locale and a translation tool look for.
     */
    public function testEveryPluralNamesTheOneCategory(): void
    {
        foreach (['en', 'fr'] as $locale) {
            /** @var array<string, string> $icu */
            $icu = require self::CATALOGUES.'/'.self::DOMAIN.'.'.$locale.'.php';

            foreach ($icu as $key => $message) {
                self::assertSame(preg_match_all('/, (?:plural|selectordinal),/', $message), preg_match_all('/(?<![\w=])one \{/', $message), self::DOMAIN.'.'.$locale.': '.$key);
            }
        }
    }
}
