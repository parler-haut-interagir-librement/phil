<?php

declare(strict_types=1);

namespace Phil\ReviewsBundle\Tests\Unit;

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
        'phil_reviews' => ['page.reviews', 'summary.average', 'summary.too_few', 'summary.criterion', 'summary.times', 'form.superlatives'],
    ];

    /**
     * @return iterable<string, array{string, string, string, array<string, int|string>, list<string>}>
     */
    public static function messages(): iterable
    {
        yield 'en, page.reviews' => ['en', 'phil_reviews', 'page.reviews', [], ['No review yet', 'One review', '2 reviews', '1.5 reviews', '1,000,000 reviews']];
        yield 'en, summary.average' => ['en', 'phil_reviews', 'summary.average', ['average' => '4.5', 'scale' => 5], ['4.5 out of 5, from 0 reviews', '4.5 out of 5, from one review', '4.5 out of 5, from 2 reviews', '4.5 out of 5, from 1.5 reviews', '4.5 out of 5, from 1,000,000 reviews']];
        yield 'en, summary.too_few' => ['en', 'phil_reviews', 'summary.too_few', ['minimum' => 3], ['0 reviews so far: an average is shown from 3 reviews.', 'One review so far: an average is shown from 3 reviews.', '2 reviews so far: an average is shown from 3 reviews.', '1.5 reviews so far: an average is shown from 3 reviews.', '1,000,000 reviews so far: an average is shown from 3 reviews.']];
        yield 'en, summary.criterion' => ['en', 'phil_reviews', 'summary.criterion', ['average' => '4.5', 'scale' => 5], ['4.5 out of 5, 0 ratings', '4.5 out of 5, one rating', '4.5 out of 5, 2 ratings', '4.5 out of 5, 1.5 ratings', '4.5 out of 5, 1,000,000 ratings']];
        yield 'en, summary.times' => ['en', 'phil_reviews', 'summary.times', [], ['0 times', 'once', '2 times', '1.5 times', '1,000,000 times']];
        yield 'en, form.superlatives' => ['en', 'phil_reviews', 'form.superlatives', [], ['Up to 0 superlatives, if you wish', 'One superlative, if you wish', 'Up to 2 superlatives, if you wish', 'Up to 1.5 superlatives, if you wish', 'Up to 1,000,000 superlatives, if you wish']];
        yield 'fr, page.reviews' => ['fr', 'phil_reviews', 'page.reviews', [], ['Aucun avis pour l’instant', 'Un avis', '2 avis', '1,5 avis', "1\u{202F}000\u{202F}000 avis"]];
        yield 'fr, summary.average' => ['fr', 'phil_reviews', 'summary.average', ['average' => '4.5', 'scale' => 5], ['4.5 sur 5, d’après 0 avis', '4.5 sur 5, d’après un avis', '4.5 sur 5, d’après 2 avis', '4.5 sur 5, d’après 1,5 avis', "4.5 sur 5, d’après 1\u{202F}000\u{202F}000 avis"]];
        yield 'fr, summary.too_few' => ['fr', 'phil_reviews', 'summary.too_few', ['minimum' => 3], ['0 avis pour l’instant : une moyenne s’affiche à partir de 3 avis.', 'Un avis pour l’instant : une moyenne s’affiche à partir de 3 avis.', '2 avis pour l’instant : une moyenne s’affiche à partir de 3 avis.', '1,5 avis pour l’instant : une moyenne s’affiche à partir de 3 avis.', "1\u{202F}000\u{202F}000 avis pour l’instant : une moyenne s’affiche à partir de 3 avis."]];
        yield 'fr, summary.criterion' => ['fr', 'phil_reviews', 'summary.criterion', ['average' => '4.5', 'scale' => 5], ['4.5 sur 5, 0 note', '4.5 sur 5, une note', '4.5 sur 5, 2 notes', '4.5 sur 5, 1,5 note', "4.5 sur 5, 1\u{202F}000\u{202F}000 notes"]];
        yield 'fr, summary.times' => ['fr', 'phil_reviews', 'summary.times', [], ['0 fois', 'une fois', '2 fois', '1,5 fois', "1\u{202F}000\u{202F}000 fois"]];
        yield 'fr, form.superlatives' => ['fr', 'phil_reviews', 'form.superlatives', [], ['Jusqu’à 0 superlatif, si vous le souhaitez', 'Un superlatif, si vous le souhaitez', 'Jusqu’à 2 superlatifs, si vous le souhaitez', 'Jusqu’à 1,5 superlatif, si vous le souhaitez', "Jusqu’à 1\u{202F}000\u{202F}000 superlatifs, si vous le souhaitez"]];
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
