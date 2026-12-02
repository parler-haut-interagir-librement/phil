<?php

declare(strict_types=1);

namespace Phil\DataTableBundle\Tests\Unit;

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
        'phil_data_table' => ['table.results', 'table.confirm.question', 'table.pagination.range'],
    ];

    /**
     * @return iterable<string, array{string, string, string, array<string, int|string>, list<string>}>
     */
    public static function messages(): iterable
    {
        yield 'en, table.results' => ['en', 'phil_data_table', 'table.results', [], ['No results.', '1 result.', '2 results.', '1.5 results.', '1,000,000 results.']];
        yield 'en, table.confirm.question' => ['en', 'phil_data_table', 'table.confirm.question', ['action' => 'Delete'], ['Delete: go ahead with these 0 rows?', 'Delete: go ahead with this row?', 'Delete: go ahead with these 2 rows?', 'Delete: go ahead with these 1.5 rows?', 'Delete: go ahead with these 1,000,000 rows?']];
        yield 'en, table.pagination.range' => ['en', 'phil_data_table', 'table.pagination.range', ['first' => 1, 'last' => 20], ['No rows', 'Row 1 of 1', 'Rows 1 to 20 of 2', 'Rows 1 to 20 of 1.5', 'Rows 1 to 20 of 1,000,000']];
        yield 'fr, table.results' => ['fr', 'phil_data_table', 'table.results', [], ['Aucun résultat.', '1 résultat.', '2 résultats.', '1,5 résultat.', "1\u{202F}000\u{202F}000 résultats."]];
        yield 'fr, table.confirm.question' => ['fr', 'phil_data_table', 'table.confirm.question', ['action' => 'Delete'], ['Delete : poursuivre pour 0 ligne ?', 'Delete : poursuivre pour cette ligne ?', 'Delete : poursuivre pour ces 2 lignes ?', 'Delete : poursuivre pour 1,5 ligne ?', "Delete : poursuivre pour ces 1\u{202F}000\u{202F}000 lignes ?"]];
        yield 'fr, table.pagination.range' => ['fr', 'phil_data_table', 'table.pagination.range', ['first' => 1, 'last' => 20], ['Aucune ligne', 'Ligne 1 sur 1', 'Lignes 1 à 20 sur 2', 'Ligne 1 sur 1,5', "Lignes 1 à 20 sur 1\u{202F}000\u{202F}000"]];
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
