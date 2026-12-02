<?php

declare(strict_types=1);

namespace Phil\ShiftsBundle\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\PhpFileLoader;
use Symfony\Component\Translation\Translator;

/**
 * The labels that follow a count, in the ICU catalogues of the bundle: every count, none, one, a fraction or a
 * million, finds its form in English and in French, where none and a fraction take the singular.
 */
#[CoversNothing]
final class PluralMessagesTest extends TestCase
{
    private const string CATALOGUES = __DIR__.'/../../translations';

    /** The keys of each ICU catalogue, by domain. */
    private const array KEYS = [
        'phil_shifts' => ['shift.minutes', 'shift.places_left', 'mine.served', 'manage.interested'],
    ];

    /**
     * @return iterable<string, array{string, string, string, array<string, int|string>, list<string>}>
     */
    public static function messages(): iterable
    {
        yield 'en, shift.minutes' => ['en', 'phil_shifts', 'shift.minutes', [], ['0 minutes', 'one minute', '2 minutes', '1.5 minutes', '1,000,000 minutes']];
        yield 'en, shift.places_left' => ['en', 'phil_shifts', 'shift.places_left', ['capacity' => 5], ['Full: 5 places taken.', 'One place left of 5.', '2 places left of 5.', '1.5 places left of 5.', '1,000,000 places left of 5.']];
        yield 'en, mine.served' => ['en', 'phil_shifts', 'mine.served', ['hours' => '1.5', 'weighted' => '2'], ['No shift served yet.', '1.5 hours served on one shift, 2 weighted.', '1.5 hours served on 2 shifts, 2 weighted.', '1.5 hours served on 1.5 shifts, 2 weighted.', '1.5 hours served on 1,000,000 shifts, 2 weighted.']];
        yield 'en, manage.interested' => ['en', 'phil_shifts', 'manage.interested', [], ['0 interested', 'one interested', '2 interested', '1.5 interested', '1,000,000 interested']];
        yield 'fr, shift.minutes' => ['fr', 'phil_shifts', 'shift.minutes', [], ['0 minute', 'une minute', '2 minutes', '1,5 minute', "1\u{202F}000\u{202F}000 minutes"]];
        yield 'fr, shift.places_left' => ['fr', 'phil_shifts', 'shift.places_left', ['capacity' => 5], ['Complet : 5 places prises.', 'Une place libre sur 5.', '2 places libres sur 5.', '1,5 place libre sur 5.', "1\u{202F}000\u{202F}000 places libres sur 5."]];
        yield 'fr, mine.served' => ['fr', 'phil_shifts', 'mine.served', ['hours' => '1.5', 'weighted' => '2'], ['Aucun quart servi pour l’instant.', '1.5 heures servies à un quart, 2 pondérées.', '1.5 heures servies à 2 quarts, 2 pondérées.', '1.5 heures servies à 1,5 quart, 2 pondérées.', "1.5 heures servies à 1\u{202F}000\u{202F}000 quarts, 2 pondérées."]];
        yield 'fr, manage.interested' => ['fr', 'phil_shifts', 'manage.interested', [], ['0 intéressé', 'un intéressé', '2 intéressés', '1,5 intéressé', "1\u{202F}000\u{202F}000 intéressés"]];
    }

    /**
     * @param array<string, int|string> $parameters
     * @param list<string>              $expected   the label for 0, 1, 2, 1.5 and 1 000 000
     */
    #[DataProvider('messages')]
    public function testEveryCountFindsItsForm(string $locale, string $domain, string $key, array $parameters, array $expected): void
    {
        $translator = $this->translator();
        $labels = array_map(static fn (int|float $count): string => $translator->trans($key, ['count' => $count] + $parameters, $domain, $locale), [0, 1, 2, 1.5, 1_000_000]);

        self::assertSame($expected, $labels);
    }

    public function testEveryLabelThatFollowsACountIsInTheIcuCatalogues(): void
    {
        foreach (self::KEYS as $domain => $keys) {
            foreach (['en', 'fr'] as $locale) {
                /** @var array<string, string> $icu */
                $icu = require self::CATALOGUES.'/'.$domain.'+intl-icu.'.$locale.'.php';
                /** @var array<string, string> $plain */
                $plain = require self::CATALOGUES.'/'.$domain.'.'.$locale.'.php';

                self::assertSame($keys, array_keys($icu), $domain.'+intl-icu.'.$locale);
                self::assertSame([], array_intersect_key($plain, $icu), $domain.'.'.$locale);
                self::assertSame([], array_filter($plain, static fn (string $message): bool => 1 === preg_match('/\\{\\d|[\\[\\]]-?\\d+,/', $message)), $domain.'.'.$locale);
            }
        }
    }

    /**
     * Each plural names the category one, which English and French need for whole numbers: an exact =1 keeps its
     * own text, and one gives the form the plural rules of the locale and a translation tool look for.
     */
    public function testEveryPluralNamesTheOneCategory(): void
    {
        foreach (self::KEYS as $domain => $keys) {
            foreach (['en', 'fr'] as $locale) {
                /** @var array<string, string> $icu */
                $icu = require self::CATALOGUES.'/'.$domain.'+intl-icu.'.$locale.'.php';

                foreach ($icu as $key => $message) {
                    self::assertSame(substr_count($message, ', plural,'), preg_match_all('/(?<![\\w=])one \\{/', $message), $domain.'+intl-icu.'.$locale.': '.$key);
                }
            }
        }
    }

    private function translator(): Translator
    {
        $translator = new Translator('en');
        $translator->addLoader('php', new PhpFileLoader());

        foreach (self::KEYS as $domain => $keys) {
            foreach (['en', 'fr'] as $locale) {
                $translator->addResource('php', self::CATALOGUES.'/'.$domain.'.'.$locale.'.php', $locale, $domain);
                $translator->addResource('php', self::CATALOGUES.'/'.$domain.'+intl-icu.'.$locale.'.php', $locale, $domain.'+intl-icu');
            }
        }

        return $translator;
    }
}
