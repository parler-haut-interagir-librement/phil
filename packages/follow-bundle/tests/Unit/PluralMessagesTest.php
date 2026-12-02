<?php

declare(strict_types=1);

namespace Phil\FollowBundle\Tests\Unit;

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
        'phil_follow' => ['followers.title'],
        'phil_notifications' => ['follow.activity.body', 'follow.activity_quiet.body'],
    ];

    /**
     * @return iterable<string, array{string, string, string, array<string, int|string>, list<string>}>
     */
    public static function messages(): iterable
    {
        yield 'en, followers.title' => ['en', 'phil_follow', 'followers.title', [], ['No follower', '1 follower', '2 followers', '1.5 followers', '1,000,000 followers']];
        yield 'fr, followers.title' => ['fr', 'phil_follow', 'followers.title', [], ['Aucun abonné', '1 abonné', '2 abonnés', '1,5 abonné', "1\u{202F}000\u{202F}000 abonnés"]];
        yield 'en, follow.activity.body' => ['en', 'phil_notifications', 'follow.activity.body', ['actor' => 'Ada'], ['0 new activities.', 'Ada added something.', '2 new activities.', '1.5 new activities.', '1,000,000 new activities.']];
        yield 'en, follow.activity_quiet.body' => ['en', 'phil_notifications', 'follow.activity_quiet.body', [], ['0 more since your last notification.', 'One more since your last notification.', '2 more since your last notification.', '1.5 more since your last notification.', '1,000,000 more since your last notification.']];
        yield 'fr, follow.activity.body' => ['fr', 'phil_notifications', 'follow.activity.body', ['actor' => 'Ada'], ['0 nouvelle activité.', 'Ada a ajouté quelque chose.', '2 nouvelles activités.', '1,5 nouvelle activité.', "1\u{202F}000\u{202F}000 nouvelles activités."]];
        yield 'fr, follow.activity_quiet.body' => ['fr', 'phil_notifications', 'follow.activity_quiet.body', [], ['0 de plus depuis votre dernière notification.', 'Une de plus depuis votre dernière notification.', '2 de plus depuis votre dernière notification.', '1,5 de plus depuis votre dernière notification.', "1\u{202F}000\u{202F}000 de plus depuis votre dernière notification."]];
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
