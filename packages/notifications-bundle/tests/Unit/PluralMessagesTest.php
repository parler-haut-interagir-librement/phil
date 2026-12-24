<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Tests\Unit;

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
        'phil_notifications' => ['centre.unread', 'digest.left', 'digest.subject.daily', 'digest.subject.weekly'],
    ];

    /**
     * @return iterable<string, array{string, string, string, array<string, int|string>, list<string>}>
     */
    public static function messages(): iterable
    {
        yield 'en, centre.unread' => ['en', 'phil_notifications', 'centre.unread', [], ['No unread notification', 'One unread notification', '2 unread notifications', '1.5 unread notifications', '1,000,000 unread notifications']];
        yield 'en, digest.left' => ['en', 'phil_notifications', 'digest.left', [], ['0 more notifications wait in your notification centre.', 'One more notification waits in your notification centre.', '2 more notifications wait in your notification centre.', '1.5 more notifications wait in your notification centre.', '1,000,000 more notifications wait in your notification centre.']];
        yield 'en, digest.subject.daily' => ['en', 'phil_notifications', 'digest.subject.daily', [], ['Your 0 notifications of the day', 'Your notification of the day', 'Your 2 notifications of the day', 'Your 1.5 notifications of the day', 'Your 1,000,000 notifications of the day']];
        yield 'en, digest.subject.weekly' => ['en', 'phil_notifications', 'digest.subject.weekly', [], ['Your 0 notifications of the week', 'Your notification of the week', 'Your 2 notifications of the week', 'Your 1.5 notifications of the week', 'Your 1,000,000 notifications of the week']];
        yield 'fr, centre.unread' => ['fr', 'phil_notifications', 'centre.unread', [], ['Aucune notification non lue', 'Une notification non lue', '2 notifications non lues', '1,5 notification non lue', "1\u{202F}000\u{202F}000 notifications non lues"]];
        yield 'fr, digest.left' => ['fr', 'phil_notifications', 'digest.left', [], ['0 autre notification vous attend dans votre centre de notifications.', 'Une autre notification vous attend dans votre centre de notifications.', '2 autres notifications vous attendent dans votre centre de notifications.', '1,5 autre notification vous attend dans votre centre de notifications.', "1\u{202F}000\u{202F}000 autres notifications vous attendent dans votre centre de notifications."]];
        yield 'fr, digest.subject.daily' => ['fr', 'phil_notifications', 'digest.subject.daily', [], ['Votre 0 notification du jour', 'Votre notification du jour', 'Vos 2 notifications du jour', 'Votre 1,5 notification du jour', "Vos 1\u{202F}000\u{202F}000 notifications du jour"]];
        yield 'fr, digest.subject.weekly' => ['fr', 'phil_notifications', 'digest.subject.weekly', [], ['Votre 0 notification de la semaine', 'Votre notification de la semaine', 'Vos 2 notifications de la semaine', 'Votre 1,5 notification de la semaine', "Vos 1\u{202F}000\u{202F}000 notifications de la semaine"]];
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
