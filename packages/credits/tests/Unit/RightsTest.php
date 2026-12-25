<?php

declare(strict_types=1);

namespace Phil\Credits\Tests\Unit;

use Phil\Credits\CreativeCommons;
use Phil\Credits\Internal\RightsLine;
use Phil\Credits\Internal\Segment;
use Phil\Credits\License;
use Phil\Credits\LocalizedText;
use Phil\Credits\Rights;
use Phil\Credits\Terms;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Rights::class)]
#[CoversClass(RightsLine::class)]
#[CoversClass(Segment::class)]
#[CoversClass(License::class)]
final class RightsTest extends TestCase
{
    use AssertsInvalidCredits;

    #[DataProvider('states')]
    public function testEachStateInWords(Rights $rights, string $english, string $french): void
    {
        self::assertSame($english, $rights->text(Terms::english()));
        self::assertSame($french, $rights->text(Terms::french()));
    }

    /**
     * @return iterable<string, array{Rights, string, string}>
     */
    public static function states(): iterable
    {
        $conditions = LocalizedText::of(['en' => 'No resale', 'fr' => 'Pas de revente !']);
        $by = License::creativeCommons(CreativeCommons::By);

        yield 'to confirm' => [Rights::toConfirm(), 'Reuse terms not stated.', 'Conditions de réutilisation non précisées.'];
        yield 'to confirm, with a holder' => [Rights::toConfirm('Ann', 2020, $conditions), '© 2020 Ann. Reuse terms not stated. No resale.', '© 2020 Ann. Conditions de réutilisation non précisées. Pas de revente !'];
        yield 'reserved' => [Rights::reserved('Ann Inc.', 2027, $conditions), '© 2027 Ann Inc. All rights reserved. No resale.', '© 2027 Ann Inc. Tous droits réservés. Pas de revente !'];
        yield 'licensed' => [Rights::licensed($by), 'Licensed under CC BY 4.0.', 'Sous licence CC BY 4.0.'];
        yield 'licensed, with a holder' => [Rights::licensed($by, 'Ann', 1, $conditions), '© 1 Ann. Licensed under CC BY 4.0. No resale.', '© 1 Ann. Sous licence CC BY 4.0. Pas de revente !'];
        yield 'permission' => [Rights::permission('Ann', null, $conditions), '© Ann. Used with permission. No resale.', '© Ann. Utilisé avec permission. Pas de revente !'];
        yield 'public domain' => [Rights::publicDomain(), 'Public domain.', 'Domaine public.'];
        yield 'given up' => [Rights::publicDomain(License::cc0(), $conditions), 'Public domain. CC0 1.0. No resale.', 'Domaine public. CC0 1.0. Pas de revente !'];
    }

    public function testTheYear(): void
    {
        self::assertSame([1, 9999], [Rights::toConfirm(year: 1)->year, Rights::permission(year: 9999)->year]);

        foreach ([0, 10_000, -1] as $year) {
            self::assertInvalid('the year of the rights is not from 1 to 9999', static fn (): Rights => Rights::reserved('Ann', $year));
        }
    }

    public function testANoticeNeedsAHolder(): void
    {
        self::assertNull(Rights::toConfirm(year: 2020)->notice());
        self::assertSame('© 2020 Ann', Rights::toConfirm(' Ann ', 2020)->notice());
        self::assertSame('© Ann', Rights::toConfirm('Ann')->notice());
    }

    public function testOnlyRightsToConfirmAreToConfirm(): void
    {
        self::assertTrue(Rights::toConfirm()->isToConfirm());
        self::assertFalse(Rights::permission()->isToConfirm());
    }

    #[DataProvider('sentences')]
    public function testASentenceEndsOnce(string $text, string $sentence): void
    {
        self::assertSame($sentence, RightsLine::sentence($text));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function sentences(): iterable
    {
        yield 'without an end' => ['Ann', 'Ann.'];
        yield 'with a letter that shares a byte with a full stop' => ['Renä', 'Renä.'];
        yield 'with a stop inside' => ['A. Writer', 'A. Writer.'];

        foreach (['.', '!', '?', '…', '。', '！', '？', '؟', '۔', '।'] as $end) {
            yield 'ending with '.$end => ['Ann'.$end, 'Ann'.$end];
        }
    }

    public function testTheCreativeCommonsLicences(): void
    {
        $license = License::creativeCommons(CreativeCommons::ByNcSa, '3.0');
        self::assertSame(['CC BY-NC-SA 3.0', 'https://creativecommons.org/licenses/by-nc-sa/3.0/'], [$license->name, $license->url]);

        foreach (['2.0', '2.5', '3.0', '4.0'] as $version) {
            self::assertStringEndsWith($version, License::creativeCommons(CreativeCommons::By, $version)->name);
        }

        foreach (['1.0', '4', '5.0', ''] as $version) {
            self::assertInvalid('the version of a Creative Commons licence is not 2.0, 2.5, 3.0 or 4.0', static fn (): License => License::creativeCommons(CreativeCommons::By, $version));
        }

        self::assertSame(['CC0 1.0', 'https://creativecommons.org/publicdomain/zero/1.0/'], array_values(get_object_vars(License::cc0())));
        self::assertNull(License::of('ORC License')->url);
    }

    public function testATextOfTheLineCarriesItsLanguage(): void
    {
        $text = LocalizedText::of(['de' => 'Ohne Gewähr', 'fr' => 'Sans garantie']);

        self::assertEquals(new Segment('Ohne Gewähr.', language: 'de'), RightsLine::localized($text, Terms::english()));
        self::assertEquals(new Segment('Sans garantie.'), RightsLine::localized($text, Terms::french()));
    }

    #[DataProvider('foreign')]
    public function testTheLanguageToMark(string $language, string $page, ?string $marked): void
    {
        $terms = str_starts_with($page, 'zh') ? Vocabulary::terms($page) : Terms::forLocale($page);

        self::assertSame($marked, RightsLine::foreign($language, $terms));
    }

    /**
     * @return iterable<string, array{string, string, string|null}>
     */
    public static function foreign(): iterable
    {
        yield 'the same' => ['fr', 'fr', null];
        yield 'two regions' => ['fr-CA', 'fr-FR', null];
        yield 'a region the page does not name' => ['en-GB', 'en', null];
        yield 'another language' => ['de-AT', 'fr', 'de-AT'];
        yield 'two scripts' => ['zh-Hans', 'zh-Hant-TW', 'zh-Hans'];
        yield 'one script' => ['zh-Hant', 'zh-Hant-TW', null];
        yield 'a variant is not a script' => ['fr-1990', 'fr', null];
    }
}
