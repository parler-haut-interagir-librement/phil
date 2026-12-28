<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit\Application;

use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Application\MarkedSegment;
use Phil\TranslationUi\Application\PageMarks;
use Phil\TranslationUi\Application\PageTranslations;
use Phil\TranslationUi\Application\SiteLanguages;
use Phil\TranslationUi\Application\TextMarks;
use Phil\TranslationUi\Tests\Unit\Fixture\Documents;
use Phil\TranslationUi\Tests\Unit\Fixture\Mode;
use Phil\TranslationUi\Tests\Unit\Fixture\World;
use Phil\Ujo\Block;
use Phil\Ujo\Document;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

#[CoversClass(MarkedSegment::class)]
#[CoversClass(PageMarks::class)]
#[CoversClass(PageTranslations::class)]
#[CoversClass(TextMarks::class)]
final class MarksTest extends TestCase
{
    public function testEveryNumberComesBack(): void
    {
        for ($number = 1; $number <= PageMarks::MAX_MARKS; ++$number) {
            self::assertSame([$number, 'Texte', false], TextMarks::split(TextMarks::wrap($number, 'Texte')));
        }
    }

    /**
     * @param callable(string): string $written
     */
    #[DataProvider('forms')]
    public function testAMarkIsRemovedInEveryForm(callable $written): void
    {
        foreach ([1, 15, 16, 4095, 5000] as $number) {
            $marked = $written(TextMarks::wrap($number, 'Été « 1 »'));

            self::assertTrue(TextMarks::isIn($marked));
            self::assertSame($written('Été « 1 »'), TextMarks::strip($marked));
            self::assertFalse(TextMarks::isIn(TextMarks::strip($marked)));
        }
    }

    /**
     * @return iterable<string, array{callable(string): string}>
     */
    public static function forms(): iterable
    {
        yield 'a page' => [static fn (string $text): string => htmlspecialchars($text, \ENT_QUOTES)];
        yield 'JSON' => [static fn (string $text): string => json_encode($text, \JSON_THROW_ON_ERROR)];
        yield 'JSON as it is' => [static fn (string $text): string => json_encode($text, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE)];
        yield 'JavaScript, escaped by Twig' => [static fn (string $text): string => strtoupper(str_replace('\\u', '\\U', trim(json_encode($text, \JSON_THROW_ON_ERROR), '"'))) |> (static fn (string $upper): string => str_replace('\\U', '\\u', $upper))];
        yield 'character references' => [static fn (string $text): string => mb_encode_numericentity($text, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8', true)];
        yield 'character references in small letters' => [static fn (string $text): string => strtolower(mb_encode_numericentity($text, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8', true))];
        yield 'an address' => [rawurlencode(...)];
        yield 'an address in small letters' => [static fn (string $text): string => strtolower(rawurlencode($text))];
    }

    /**
     * What has nothing to do with a mark stays, however close.
     */
    public function testTheNeighboursOfAMarkStay(): void
    {
        $text = "\u{10FFDF}\u{10FFF3}\u{10FFFD}\u{100000} \\udbff\\udff3 \\udbff\\udfdf &#x10FFF3; &#x10FFDF; %F4%8F%BF%B3 %F4%8F%BF%9F &#x10FFF";

        self::assertFalse(TextMarks::isIn($text));
        self::assertSame($text, TextMarks::strip($text));
    }

    public function testATextAlreadyMarkedIsMarkedOnce(): void
    {
        self::assertSame(TextMarks::wrap(2, 'a'), TextMarks::wrap(2, TextMarks::wrap(1, 'a')));
    }

    public function testATextCutInItsMarks(): void
    {
        $marked = 'A '.TextMarks::wrap(31, 'texte').' B';

        self::assertSame(['A ', 31, 'texte', false, ' B'], TextMarks::split($marked));
        self::assertSame(['A ', 31, 'tex'], TextMarks::split(mb_substr($marked, 0, 9)));
        self::assertSame(['A '], TextMarks::split(mb_substr($marked, 0, 4)));
        self::assertSame(["\xE9 texte"], TextMarks::split("\xE9 ".TextMarks::wrap(1, 'texte')), 'a text that is not UTF-8 is cleaned');
        self::assertSame([], TextMarks::split(''));
    }

    public function testStrippingGivesTheTextBack(): void
    {
        $random = new Randomizer(new Mt19937(20270301));

        for ($run = 0; $run < 500; ++$run) {
            $text = implode('', array_map(static fn (): string => mb_chr([$random->getInt(0x20, 0x7E), $random->getInt(0xA0, 0xD7FF), $random->getInt(0x1F300, 0x1FAFF)][$random->getInt(0, 2)]), range(1, $random->getInt(1, 40))));

            self::assertSame($text, TextMarks::strip(TextMarks::wrap($random->getInt(1, 5000), $text)));
        }
    }

    public function testATextHasOneNumberInAPage(): void
    {
        $marks = new PageMarks();
        $fr = LanguageTag::of('fr');

        self::assertSame(TextMarks::wrap(1, 'Un'), $marks->mark('a', $fr, 'k', 'Un'));
        self::assertSame(TextMarks::wrap(2, 'Un'), $marks->mark('a', LanguageTag::of('fr-CA'), 'k', 'Un'));
        self::assertSame(TextMarks::wrap(3, 'Un'), $marks->mark('a', $fr, 'l', 'Un'));
        self::assertSame(TextMarks::wrap(4, 'Un'), $marks->mark('b', $fr, 'k', 'Un'));
        self::assertSame(TextMarks::wrap(1, 'Encore'), $marks->mark('a', $fr, 'k', 'Encore'));
        self::assertEquals(new MarkedSegment('a', $fr, 'k', 'Un'), $marks->all()[1]);
        self::assertSame([1, 2, 3, 4], array_keys($marks->all()));

        $marks->reset();
        self::assertSame([], $marks->all());
        self::assertSame(TextMarks::wrap(1, 'Deux'), $marks->mark('b', $fr, 'k', 'Deux'));
    }

    public function testTheExcerptIsShortAndPlain(): void
    {
        $marks = new PageMarks();
        $marks->mark('a', LanguageTag::of('fr'), 'k', '<b>'.TextMarks::wrap(9, 'Été').'</b> &amp; '.str_repeat('é', 80));
        $marks->mark('a', LanguageTag::of('fr'), 'l', str_repeat('é', 60));

        self::assertSame('Été & '.str_repeat('é', 53).'…', $marks->all()[1]->excerpt);
        self::assertSame(str_repeat('é', 60), $marks->all()[2]->excerpt);
    }

    public function testAPageHasNoMoreThanFiveThousandMarks(): void
    {
        $marks = new PageMarks();
        $fr = LanguageTag::of('fr');

        for ($number = 1; $number < PageMarks::MAX_MARKS; ++$number) {
            $marks->mark('a', $fr, 'k'.$number, 'x');
        }

        self::assertTrue(TextMarks::isIn($marks->mark('a', $fr, 'last', 'x')));
        self::assertSame('x', $marks->mark('a', $fr, 'more', 'x'));
        self::assertTrue(TextMarks::isIn($marks->mark('a', $fr, 'k1', 'x')));
        self::assertCount(PageMarks::MAX_MARKS, $marks->all());
    }

    public function testATranslatorGetsEachTextOfAContentMarked(): void
    {
        $world = new World();
        $page = $world->page('Hello', 'World', 'Bye', 'Night');
        $world->translate($page, 'fr', 'Bonjour');
        $world->suggest($page, 'fr', 'Monde', 'p2/text');
        $world->translate($page, 'fr', 'Adieu', 'p3/text');
        $world->translate($page, 'fr-CA', 'Allô');
        // The page the site draws has changed since.
        $source = Documents::page('Hello', 'World', 'Bye!', 'Night');
        $marks = new PageMarks();

        self::assertSame(
            [TextMarks::wrap(1, 'Allô'), TextMarks::wrap(2, 'World'), TextMarks::wrap(3, 'Bye!'), TextMarks::wrap(4, 'Night')],
            $this->texts($this->translations($world, $marks, new Mode())->translated('page:1', $source, LanguageTag::of('fr-CA'))),
        );
        self::assertSame(['p1/text', 'p2/text', 'p3/text', 'p4/text'], array_map(static fn (MarkedSegment $segment): string => $segment->key, array_values($marks->all())));
        self::assertSame(TextMarks::wrap(5, 'Bonjour'), $this->texts($this->translations($world, $marks, new Mode())->translated('page:1', $source, LanguageTag::of('fr')))[0]);
    }

    /**
     * @param callable(World, Mode): void $change what makes the page unmarked
     */
    #[DataProvider('unmarked')]
    public function testAnybodyElseGetsTheSameDocumentAsBefore(callable $change, string $reference = 'page:1', string $language = 'fr'): void
    {
        $world = new World();
        $world->translate($world->page('Hello', 'World'), 'fr', 'Bonjour');

        $mode = new Mode();
        $change($world, $mode);
        $marks = new PageMarks();
        $source = Documents::page('Hello', 'World');

        self::assertEquals($world->translations->translated($reference, $source, LanguageTag::of($language)), $this->translations($world, $marks, $mode)->translated($reference, $source, LanguageTag::of($language)));
        self::assertSame([], $marks->all());
    }

    /**
     * @return iterable<string, array{0: callable(World, Mode): void, 1?: string, 2?: string}>
     */
    public static function unmarked(): iterable
    {
        $nothing = static function (): void {};

        yield 'a visitor' => [static function (World $world, Mode $mode): void { $mode->isOn = false; }];
        yield 'a translator of another language' => [static function (World $world): void { $world->policy->languages = ['de']; }];
        yield 'a language the site does not have' => [$nothing, 'page:1', 'it'];
        yield 'its own language' => [$nothing, 'page:1', 'en'];
        yield 'a content no provider has' => [$nothing, 'page:2'];
        yield 'a reference that cannot be one' => [$nothing, 'page/1'];
        yield 'a content not meant for the language' => [static function (World $world): void { $world->documents->add('page:1', Documents::page('Hello', 'World'), languages: ['de']); }];
    }

    /**
     * What `doc/contents.md` says of a text that moved: the public page reads its source until the content is prepared.
     */
    public function testATextThatMovedIsReadInItsLanguageOncePrepared(): void
    {
        $world = new World();
        $page = $world->page('Hello');
        $world->translate($page, 'fr', 'Bonjour');
        $moved = $world->rewrite($page, Documents::page('New', 'Hello'));
        $mode = new Mode();
        $mode->isOn = false;

        $translations = $this->translations($world, new PageMarks(), $mode);
        $french = LanguageTag::of('fr');

        self::assertSame(['New', 'Hello'], $this->texts($translations->translated('page:1', $moved->source->content, $french)));

        $world->prepare($moved, 'fr');

        self::assertSame(['New', 'Bonjour'], $this->texts($translations->translated('page:1', $moved->source->content, $french)));
    }

    private function translations(World $world, PageMarks $marks, Mode $mode): PageTranslations
    {
        return new PageTranslations($world->translations, $world->segmenter, $marks, $mode, $world->policy, $world->site, new SiteLanguages(['fr', 'fr-CA', 'en', 'de']));
    }

    /**
     * @return list<mixed>
     */
    private function texts(Document $document): array
    {
        return array_map(static fn (Block $block): mixed => $block->data['text'] ?? null, $document->blocks);
    }

    /**
     * A document, a language and a key run together would give the same name to two texts.
     */
    public function testTwoTextsWhosePlacesReadAlikeHaveTheirOwnNumbers(): void
    {
        $marks = new PageMarks();
        $marks->mark('a', LanguageTag::of('sfr'), 'k', 'x');
        $marks->mark('as', LanguageTag::of('fr'), 'k', 'x');
        $marks->mark('a', LanguageTag::of('fr'), 'k', 'x');
        $marks->mark('a', LanguageTag::of('fr-CA'), 'k', 'x');
        $marks->mark('a', LanguageTag::of('fr'), '-CAk', 'x');

        self::assertCount(5, $marks->all());
    }

    public function testHalfAMarkIsNoNumber(): void
    {
        self::assertSame(['abc'], TextMarks::split(TextMarks::OPEN.'abc'));
        self::assertSame(['abc'], TextMarks::split('abc'.TextMarks::NUMBERED));
        self::assertSame(['a', false], TextMarks::split(TextMarks::OPEN.'a'.TextMarks::CLOSE));
    }
}
