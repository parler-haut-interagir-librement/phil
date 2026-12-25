<?php

declare(strict_types=1);

namespace Phil\ConversationBundle\Tests\Unit;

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
        'phil_conversation' => ['inbox.unread', 'inbox.new'],
        'phil_notifications' => ['phil_conversation.message.body'],
    ];

    /**
     * @return iterable<string, array{string, string, string, array<string, int|string>, list<string>}>
     */
    public static function messages(): iterable
    {
        yield 'en, inbox.unread' => ['en', 'phil_conversation', 'inbox.unread', [], ['No unread conversation', 'One unread conversation', '2 unread conversations', '1.5 unread conversations', '1,000,000 unread conversations']];
        yield 'en, inbox.new' => ['en', 'phil_conversation', 'inbox.new', [], ['0 new', 'One new', '2 new', '1.5 new', '1,000,000 new']];
        yield 'en, message.body' => ['en', 'phil_notifications', 'phil_conversation.message.body', [], ['You have 0 new messages.', 'You have a new message.', 'You have 2 new messages.', 'You have 1.5 new messages.', 'You have 1,000,000 new messages.']];
        yield 'fr, message.body' => ['fr', 'phil_notifications', 'phil_conversation.message.body', [], ['Vous avez 0 nouveau message.', 'Vous avez un nouveau message.', 'Vous avez 2 nouveaux messages.', 'Vous avez 1,5 nouveau message.', "Vous avez 1\u{202F}000\u{202F}000 nouveaux messages."]];
        yield 'fr, inbox.unread' => ['fr', 'phil_conversation', 'inbox.unread', [], ['Aucune conversation non lue', 'Une conversation non lue', '2 conversations non lues', '1,5 conversation non lue', "1\u{202F}000\u{202F}000 conversations non lues"]];
        yield 'fr, inbox.new' => ['fr', 'phil_conversation', 'inbox.new', [], ['0 nouveau', 'Un nouveau', '2 nouveaux', '1,5 nouveau', "1\u{202F}000\u{202F}000 nouveaux"]];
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
