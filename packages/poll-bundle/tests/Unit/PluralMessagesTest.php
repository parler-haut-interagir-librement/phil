<?php

declare(strict_types=1);

namespace Phil\PollBundle\Tests\Unit;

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
        'phil_poll' => ['ballot.help.seats', 'results.ballots', 'results.abstentions', 'results.mean'],
    ];

    /**
     * @return iterable<string, array{string, string, string, array<string, int|string>, list<string>}>
     */
    public static function messages(): iterable
    {
        yield 'en, ballot.help.seats' => ['en', 'phil_poll', 'ballot.help.seats', [], ['0 seats are filled.', 'One seat is filled.', '2 seats are filled.', '1.5 seats are filled.', '1,000,000 seats are filled.']];
        yield 'en, results.ballots' => ['en', 'phil_poll', 'results.ballots', [], ['No ballot.', '1 ballot.', '2 ballots.', '1.5 ballots.', '1,000,000 ballots.']];
        yield 'en, results.abstentions' => ['en', 'phil_poll', 'results.abstentions', [], ['0 of them blank.', '1 of them blank.', '2 of them blank.', '1.5 of them blank.', '1,000,000 of them blank.']];
        yield 'en, results.mean' => ['en', 'phil_poll', 'results.mean', ['mean' => '4.20'], ['Mean mark: 4.20, from 0 marks.', 'Mean mark: 4.20, from 1 mark.', 'Mean mark: 4.20, from 2 marks.', 'Mean mark: 4.20, from 1.5 marks.', 'Mean mark: 4.20, from 1,000,000 marks.']];
        yield 'fr, ballot.help.seats' => ['fr', 'phil_poll', 'ballot.help.seats', [], ['0 siège est à pourvoir.', 'Un siège est à pourvoir.', '2 sièges sont à pourvoir.', '1,5 siège est à pourvoir.', "1\u{202F}000\u{202F}000 sièges sont à pourvoir."]];
        yield 'fr, results.ballots' => ['fr', 'phil_poll', 'results.ballots', [], ['Aucun bulletin.', '1 bulletin.', '2 bulletins.', '1,5 bulletin.', "1\u{202F}000\u{202F}000 bulletins."]];
        yield 'fr, results.abstentions' => ['fr', 'phil_poll', 'results.abstentions', [], ['Dont 0 blanc.', 'Dont 1 blanc.', 'Dont 2 blancs.', 'Dont 1,5 blanc.', "Dont 1\u{202F}000\u{202F}000 blancs."]];
        yield 'fr, results.mean' => ['fr', 'phil_poll', 'results.mean', ['mean' => '4.20'], ['Note moyenne : 4.20, sur 0 note.', 'Note moyenne : 4.20, sur 1 note.', 'Note moyenne : 4.20, sur 2 notes.', 'Note moyenne : 4.20, sur 1,5 note.', "Note moyenne : 4.20, sur 1\u{202F}000\u{202F}000 notes."]];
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
