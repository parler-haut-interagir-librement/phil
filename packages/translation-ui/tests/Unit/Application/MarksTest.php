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

    /**
     * An address read before the marks left it was judged with them: what it becomes without them was never checked.
     */
    #[DataProvider('revealed')]
    public function testRemovingAMarkNeverMakesAnAddressOrATag(string $html, string $expected): void
    {
        self::assertSame($expected, TextMarks::strip($html));
        self::assertSame($expected, TextMarks::strip(TextMarks::strip($html)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function revealed(): iterable
    {
        $mark = TextMarks::OPEN;
        $gone = "\u{FFFD}";

        foreach (['href', 'src', 'action', 'formaction', 'xlink:href', 'srcset', 'poster'] as $attribute) {
            yield $attribute => [\sprintf('<a %s="java%sscript:alert(1)">', $attribute, $mark), \sprintf('<a %s="java%sscript:alert(1)">', $attribute, $gone)];
        }

        yield 'in an address' => ['<a href="java%F4%8F%BF%B0script:alert(1)">', '<a href="java%EF%BF%BDscript:alert(1)">'];
        yield 'a character reference' => ['<a href="java&#x10FFF0;script:alert(1)">', '<a href="java&#xFFFD;script:alert(1)">'];
        yield 'JSON' => ['{"url":"java\udbff\udff0script:alert(1)"}', '{"url":"java\ufffdscript:alert(1)"}'];
        yield 'cut in two by another' => ['<a href="java%F4%8F%BF%F4%8F%BF%B0%B0script:alert(1)">', '<a href="java%EF%BF%BDscript:alert(1)">'];
        yield 'cut in two by another, in bytes' => ["<a href=\"java\xF4\x8F\xBF".$mark."\xB0script:alert(1)\">", \sprintf('<a href="java%sscript:alert(1)">', $gone)];
        yield 'before the scheme' => ['<a href="'.TextMarks::wrap(12, 'javascript:alert(1)').'">', \sprintf('<a href="%sjavascript:alert(1)">', $gone)];
        yield 'before the colon' => ['<a href="JavaScript'.$mark.':alert(1)">', \sprintf('<a href="JavaScript%s:alert(1)">', $gone)];
        yield 'a space after the colon' => ['<a href="java'.$mark.'script: alert(1)">', \sprintf('<a href="java%sscript: alert(1)">', $gone)];
        yield 'many marks' => ['<a href="j'.$mark.'a'.$mark.$mark.'vascript:alert(1)">', \sprintf('<a href="j%1$sa%1$svascript:alert(1)">', $gone)];
        yield 'a tab' => ["<a href=\"java\t".$mark.'script:alert(1)">', \sprintf("<a href=\"java\t%sscript:alert(1)\">", $gone)];
        yield 'a line break' => ['<a href="java'.$mark."\r\nscript:alert(1)\">", \sprintf("<a href=\"java%s\r\nscript:alert(1)\">", $gone)];
        yield 'a tab as a reference' => ['<a href="java'.$mark.'&#9;script&Tab;:alert(1)">', \sprintf('<a href="java%s&#9;script&Tab;:alert(1)">', $gone)];
        yield 'a colon as a reference' => ['<a href="java'.$mark.'script&#x3A;alert(1)">', \sprintf('<a href="java%sscript&#x3A;alert(1)">', $gone)];
        yield 'a colon as a name' => ['<a href="java'.$mark.'script&colon;alert(1)">', \sprintf('<a href="java%sscript&colon;alert(1)">', $gone)];
        yield 'a colon in a script' => ['"java\udbff\udff0script\u003Aalert(1)"', '"java\ufffdscript\u003Aalert(1)"'];
        yield 'an image in an address' => ['<iframe src="da'.$mark.'ta:text/html,x">', \sprintf('<iframe src="da%sta:text/html,x">', $gone)];
        yield 'another site' => ['<a href="https'.$mark.'://evil.example">', \sprintf('<a href="https%s://evil.example">', $gone)];
        yield 'another site after the colon' => ['<a href="https:'.$mark.'//evil.example">', \sprintf('<a href="https:%s//evil.example">', $gone)];
        yield 'another site, without a scheme' => ['<a href="/'.$mark.'/evil.example">', \sprintf('<a href="/%s/evil.example">', $gone)];
        yield 'another site, before the slashes' => ['<a href="'.$mark.'//evil.example">', \sprintf('<a href="%s//evil.example">', $gone)];
        yield 'another site, with a backslash' => ['<a href="/'.$mark.'\\evil.example">', \sprintf('<a href="/%s\\evil.example">', $gone)];
        yield 'another site, with a line break' => ["<a href=\"/\n".$mark."\t/evil.example\">", \sprintf("<a href=\"/\n%s\t/evil.example\">", $gone)];
        yield 'another site, with references' => ['<a href="&#x2F;&#x10FFF0;&#x2F;evil.example">', '<a href="&#x2F;&#xFFFD;&#x2F;evil.example">'];
        yield 'another site, in JSON' => ['"\/\udbff\udff0\/evil.example"', '"\/\ufffd\/evil.example"'];
        yield 'the second image of a set' => ['<img srcset="/a.png 1x, java'.$mark.'script:b 2x">', \sprintf('<img srcset="/a.png 1x, java%sscript:b 2x">', $gone)];
        yield 'a style' => ['<p style="background:u'.$mark.'rl(/a.png)">', \sprintf('<p style="background:u%srl(/a.png)">', $gone)];
        yield 'a style in simple quotes' => ["<p style='width:expr".$mark."ession(1)'>", \sprintf("<p style='width:expr%session(1)'>", $gone)];
        foreach (['a space' => ' ', 'a null byte' => "\0", 'a control character' => "\x1F", 'a line break' => "\n", 'spaces' => str_repeat(' ', 40), 'a decimal reference' => '&#32;', 'a longer one' => '&#00031;', 'one without its end' => '&#32', 'a hexadecimal one' => '&#x20;', 'a control character as a reference' => '&#x1f;', 'a hexadecimal one without its end' => '&#x01', 'a name' => '&NewLine;'] as $name => $blank) {
            yield $name.' before a script' => ['<a href="'.$mark.$blank.'javascript:alert(1)">', \sprintf('<a href="%s%sjavascript:alert(1)">', $gone, $blank)];
            yield $name.' before another site' => ['<a href="'.$mark.$blank.'https://evil.example">', \sprintf('<a href="%s%shttps://evil.example">', $gone, $blank)];
            yield $name.' before the slashes' => ['<a href="'.$mark.$blank.'//evil.example">', \sprintf('<a href="%s%s//evil.example">', $gone, $blank)];
        }

        yield 'references without their end' => ['<a href="java'.$mark.'&#9script&#58alert(1)">', \sprintf('<a href="java%s&#9script&#58alert(1)">', $gone)];
        yield 'slashes without their end' => ['<a href="&#47'.$mark.'&#x2Fwww.example">', \sprintf('<a href="&#47%s&#x2Fwww.example">', $gone)];
        yield 'a space, then a script spaced out' => ['<a href="'.$mark.' javascript: alert(1)">', \sprintf('<a href="%s javascript: alert(1)">', $gone)];
        yield 'a space on both sides' => ['<a href=" '.$mark.' javascript:alert(1)">', \sprintf('<a href=" %s javascript:alert(1)">', $gone)];
        yield 'a space between two marks' => ['<a href="'.$mark.' '.$mark.' vb'.$mark.'script:a">', \sprintf('<a href="%1$s %1$s vb%1$sscript:a">', $gone)];
        yield 'a space, without quotes' => ['<a href='.$mark.'&#32;javascript:alert(1)>', \sprintf('<a href=%s&#32;javascript:alert(1)>', $gone)];
        yield 'a space, in simple quotes' => ["<a href='".$mark." javascript:alert(1)'>", \sprintf("<a href='%s javascript:alert(1)'>", $gone)];
        yield 'a space, in an address alone' => [$mark.' javascript:alert(1)', $gone.' javascript:alert(1)'];
        yield 'a space, in a feed' => ['<link>'.$mark.' https://evil.example</link>', \sprintf('<link>%s https://evil.example</link>', $gone)];
        yield 'a space, in the second value of a drawing' => ['<animate values="/a; '.$mark.' javascript:b"/>', \sprintf('<animate values="/a; %s javascript:b"/>', $gone)];
        yield 'a space, in JSON' => ['{"url":"\udbff\udff0\u0020javascript:alert(1)"}', '{"url":"\ufffd\u0020javascript:alert(1)"}'];
        yield 'a space, in a page inside JSON' => ['"\u003Ca href=\u0022\udbff\udff0 javascript:b\u0022\u003E"', '"\u003Ca href=\u0022\ufffd javascript:b\u0022\u003E"'];
        yield 'a space, in the bytes of an address' => ['<a href="%F4%8F%BF%B0 javascript:alert(1)">', '<a href="%EF%BF%BD javascript:alert(1)">'];
        yield 'a drawing' => ['<svg><animate attributeName="href" values="/a;java'.$mark.'script:b"/></svg>', \sprintf('<svg><animate attributeName="href" values="/a;java%sscript:b"/></svg>', $gone)];
        yield 'a tag' => ['<scr'.$mark.'ipt>', \sprintf('<scr%sipt>', $gone)];
        yield 'the start of a tag' => ['<'.$mark.'script>', \sprintf('<%sscript>', $gone)];
        yield 'the end of a name' => ['<script'.$mark.'>', \sprintf('<script%s>', $gone)];
        yield 'a comment' => ['<!-'.$mark.'-', \sprintf('<!-%s-', $gone)];
        yield 'an end tag, in a script' => ['"</scr%F4%8F%BF%B0ipt>"', '"</scr%EF%BF%BDipt>"'];
    }

    /**
     * What a template writes around a marked text is no address.
     */
    #[DataProvider('labels')]
    public function testOrdinaryTextsLeaveNoTrace(string $marked, string $expected): void
    {
        self::assertSame($expected, TextMarks::strip($marked));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function labels(): iterable
    {
        yield 'a label and its value' => ['<a title="'.TextMarks::wrap(1, 'Prix').': 5">', '<a title="Prix: 5">'];
        yield 'a colon in the text' => ['<a title="'.TextMarks::wrap(1, 'Prix:').'">', '<a title="Prix:">'];
        yield 'a colon, then a text' => ['<a title="'.TextMarks::wrap(1, 'Nom: Ada').'">', '<a title="Nom: Ada">'];
        yield 'an hour' => ['<a title="'.TextMarks::wrap(1, '12:30').'">', '<a title="12:30">'];
        yield 'lines of a file' => [TextMarks::wrap(1, 'Nom:')."\r\n42", "Nom:\r\n42"];
        yield 'JSON' => ['{"a":"'.TextMarks::wrap(1, 'Nom:').'\n","'.TextMarks::wrap(2, 'b').'":1}', '{"a":"Nom:\n","b":1}'];
        yield 'an hour on another line, in JSON' => ['"'.TextMarks::wrap(1, '5').'\n'.TextMarks::wrap(2, '12').':30"', '"5\n12:30"'];
        yield 'an address after a text' => ['<a title="'.TextMarks::wrap(1, 'Voir').' https://example.org">', '<a title="Voir https://example.org">'];
        yield 'a comment after a text' => ['"'.TextMarks::wrap(1, 'x').'" // y', '"x" // y'];
        yield 'a text that starts with a space' => ['<p>'.TextMarks::wrap(1, ' et ').'</p>', '<p> et </p>'];
        yield 'a label that starts with a space' => ['<p>'.TextMarks::wrap(1, ' Prix : 5').'</p>', '<p> Prix : 5</p>'];
        yield 'an hour after a space' => ['<p>'.TextMarks::wrap(1, ' 12:30').'</p>', '<p> 12:30</p>'];
        yield 'a text in an address' => ['<a href="https://example.org/'.rawurlencode(TextMarks::wrap(1, 'été')).'?q='.rawurlencode(TextMarks::wrap(2, 'a:b')).'">', '<a href="https://example.org/%C3%A9t%C3%A9?q=a%3Ab">'];
        yield 'two texts and a slash' => ['<a title="'.TextMarks::wrap(1, 'un').'/'.TextMarks::wrap(2, 'deux').'">', '<a title="un/deux">'];
        yield 'an address read by a person' => ['&lt;'.TextMarks::wrap(1, 'nom').'&gt;', '&lt;nom&gt;'];
    }

    /**
     * Marked, an address could no longer be checked by what draws it.
     */
    public function testAnAddressIsNotMarked(): void
    {
        $marks = new PageMarks();
        $fr = LanguageTag::of('fr');

        foreach (['https://example.org/fr', '//example.org', '/\\example.org', ' mailto:a@example.org', 'JavaScript:alert(1)'] as $address) {
            self::assertSame($address, $marks->mark('a', $fr, $address, $address));
        }

        self::assertSame([], $marks->all());

        foreach (['Nom:', 'Voir https://example.org', 'Nom: Ada', '/fr/page', '12:30'] as $text) {
            self::assertTrue(TextMarks::isIn($marks->mark('a', $fr, $text, $text)), $text);
        }
    }

    public function testManyNestedMarksAreReadOnce(): void
    {
        $text = str_repeat('%F4%8F%BF', 20_000).str_repeat('%B0', 20_000);
        $start = hrtime(true);

        self::assertFalse(TextMarks::isIn(TextMarks::strip($text)));
        self::assertLessThan(2_000_000_000, hrtime(true) - $start);
    }

    /**
     * Eight times the text, about eight times the time: a time that grew with the square would be 64 times longer.
     */
    #[DataProvider('repeated')]
    public function testTheTimeFollowsTheLength(string $piece): void
    {
        $short = str_repeat($piece, 2_048);
        $long = str_repeat($piece, 16_384);
        TextMarks::strip($short);
        // A busy machine spoils one measure, not twenty: the best of each is kept until they agree.
        $shortest = \INF;
        $longest = \INF;
        for ($try = 0; $try < 20 && $longest >= 24 * $shortest; ++$try) {
            $shortest = min($shortest, $this->quickest($short));
            $longest = min($longest, $this->quickest($long));
        }

        self::assertLessThan(24 * $shortest, $longest);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function repeated(): iterable
    {
        foreach (['raw' => TextMarks::OPEN, 'in an address' => '%F4%8F%BF%B0', 'a reference' => '&#x10FFF0;', 'JSON' => '\\udbff\\udff0'] as $form => $mark) {
            yield 'marks, '.$form => [$mark];
            yield 'marks and tabs, '.$form => [$mark."\t"];
            yield 'letters and marks, '.$form => ['a'.$mark];
            yield 'marks and digits, '.$form => [$mark.'5'];
            yield 'letters, tabs and marks, '.$form => ["a\t".$mark];
            yield 'marks and spaces, '.$form => [$mark.' '];
            yield 'quotes, marks and spaces, '.$form => ['"'.$mark.' '];
            yield 'marks and spaces as references, '.$form => ['&#32;'.$mark];
            yield 'letters, marks and tabs as references, '.$form => ['&Tab;'.$mark.'a'];
            yield 'slashes and marks, '.$form => ['/'.$mark];
        }
    }

    /**
     * Sixteen marks in a row leave without a trace; a longer run is never one of a page.
     */
    public function testALongRunOfMarksLeavesATrace(): void
    {
        $mark = TextMarks::OPEN;

        self::assertSame('ab', TextMarks::strip('a'.str_repeat($mark, 16).'b'));
        self::assertSame("a\u{FFFD}b", TextMarks::strip('a'.str_repeat($mark, 17).'b'));
        self::assertSame("a\t\t\tb", TextMarks::strip('a'.str_repeat($mark, 5)."\t".str_repeat($mark, 5)."\t".str_repeat($mark, 6)."\tb"));
        self::assertSame("a\u{FFFD}\t\u{FFFD}b", TextMarks::strip('a'.str_repeat($mark, 8)."\t".str_repeat($mark, 9).'b'));
        self::assertSame('a%EF%BF%BDb', TextMarks::strip('a'.str_repeat('%F4%8F%BF%B0', 17).'b'));
        // Two texts far apart, and a column of texts, are ordinary.
        self::assertSame("un\n".str_repeat(' ', 200).'deux', TextMarks::strip(TextMarks::wrap(4999, 'un')."\n".str_repeat(' ', 200).TextMarks::wrap(5000, 'deux')));
        self::assertSame(str_repeat("nom\n", 5_000), TextMarks::strip(str_repeat(TextMarks::wrap(4999, 'nom')."\n", 5_000)));
    }

    /**
     * However many marks hide it, and wherever they are.
     */
    public function testNoNumberOfMarksHidesAScript(): void
    {
        foreach ([TextMarks::OPEN, TextMarks::OPEN."\t", '%F4%8F%BF%B0', '&#x10FFF0;'] as $mark) {
            foreach ([1, 15, 16, 17, 40, 5_000] as $times) {
                $run = str_repeat($mark, $times);

                foreach ([$run.'javascript:alert(1)', 'java'.$run.'script:alert(1)', 'javascript'.$run.':alert(1)', implode($run, str_split('javascript')).':alert(1)'] as $address) {
                    $stripped = TextMarks::strip('<a href="'.$address.'">');

                    self::assertFalse(TextMarks::isIn($stripped));
                    self::assertStringNotContainsString('="javascript:', str_replace("\t", '', $stripped));
                    self::assertMatchesRegularExpression('/\x{FFFD}|%EF%BF%BD|&#xFFFD;/u', $stripped);
                }
            }
        }
    }

    /**
     * Each letter after a mark may start a scheme.
     */
    public function testALongSchemeIsReadWhole(): void
    {
        self::assertSame(str_repeat("a\u{FFFD}", 2_000).':b', TextMarks::strip(str_repeat('a'.TextMarks::OPEN, 2_000).':b'));
        // The marks before its first letter are those of another text.
        self::assertSame("5\u{FFFD}\na\u{FFFD}:b c", TextMarks::strip(TextMarks::OPEN.'5'.TextMarks::OPEN."\na".TextMarks::OPEN.':b c'));
        self::assertSame('12:30', TextMarks::strip('12'.TextMarks::OPEN.':'.TextMarks::OPEN.'30'));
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
            // What looks like an address or a tag is the matter of the tests above.
            $text = strtr($text, ':<', '  ');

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

    private function quickest(string $text): float
    {
        return min(array_map(static function () use ($text): float {
            $start = microtime(true);
            TextMarks::strip($text);

            return microtime(true) - $start;
        }, range(1, 3)));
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
