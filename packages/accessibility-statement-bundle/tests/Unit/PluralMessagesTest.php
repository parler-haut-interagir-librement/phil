<?php

declare(strict_types=1);

namespace Phil\AccessibilityStatementBundle\Tests\Unit;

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
        'phil_accessibility_statement' => ['content.occurrences', 'feedback.response_days', 'preparation.pages'],
    ];

    /**
     * @return iterable<string, array{string, string, string, array<string, int|string>, list<string>}>
     */
    public static function messages(): iterable
    {
        yield 'en, content.occurrences' => ['en', 'phil_accessibility_statement', 'content.occurrences', [], ['Found 0 times by the last evaluation.', 'Found once by the last evaluation.', 'Found 2 times by the last evaluation.', 'Found 1.5 times by the last evaluation.', 'Found 1,000,000 times by the last evaluation.']];
        yield 'en, feedback.response_days' => ['en', 'phil_accessibility_statement', 'feedback.response_days', [], ['We answer within 0 days.', 'We answer within a day.', 'We answer within 2 days.', 'We answer within 1.5 days.', 'We answer within 1,000,000 days.']];
        yield 'en, preparation.pages' => ['en', 'phil_accessibility_statement', 'preparation.pages', [], ['0 pages were evaluated.', 'One page was evaluated.', '2 pages were evaluated.', '1.5 pages were evaluated.', '1,000,000 pages were evaluated.']];
        yield 'fr, content.occurrences' => ['fr', 'phil_accessibility_statement', 'content.occurrences', [], ['Relevé 0 fois lors de la dernière évaluation.', 'Relevé une fois lors de la dernière évaluation.', 'Relevé 2 fois lors de la dernière évaluation.', 'Relevé 1,5 fois lors de la dernière évaluation.', "Relevé 1\u{202F}000\u{202F}000 fois lors de la dernière évaluation."]];
        yield 'fr, feedback.response_days' => ['fr', 'phil_accessibility_statement', 'feedback.response_days', [], ['Nous répondons dans un délai de 0 jour.', 'Nous répondons en un jour.', 'Nous répondons dans un délai de 2 jours.', 'Nous répondons dans un délai de 1,5 jour.', "Nous répondons dans un délai de 1\u{202F}000\u{202F}000 jours."]];
        yield 'fr, preparation.pages' => ['fr', 'phil_accessibility_statement', 'preparation.pages', [], ['0 page a été évaluée.', 'Une page a été évaluée.', '2 pages ont été évaluées.', '1,5 page a été évaluée.', "1\u{202F}000\u{202F}000 pages ont été évaluées."]];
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
