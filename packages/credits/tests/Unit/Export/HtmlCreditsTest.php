<?php

declare(strict_types=1);

namespace Phil\Credits\Tests\Unit\Export;

use Dom\HTMLDocument;
use Phil\CreationDisclosure\CreationDisclosure;
use Phil\CreationDisclosure\DigitalSourceType;
use Phil\CreationDisclosure\Part;
use Phil\Credits\Attribution;
use Phil\Credits\Contributor;
use Phil\Credits\Credit;
use Phil\Credits\CreditGroup;
use Phil\Credits\Credits;
use Phil\Credits\Export\HtmlCredits;
use Phil\Credits\License;
use Phil\Credits\LocalizedText;
use Phil\Credits\Relator;
use Phil\Credits\Rights;
use Phil\Credits\Role;
use Phil\Credits\StandardGroup;
use Phil\Credits\Terms;
use Phil\Credits\Tests\Unit\AssertsInvalidCredits;
use Phil\Credits\Tests\Unit\Works;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(HtmlCredits::class)]
final class HtmlCreditsTest extends TestCase
{
    use AssertsInvalidCredits;

    public function testThePageInEnglish(): void
    {
        self::assertSame(<<<'HTML'
            <div class="phil-credits">
            <h2 id="credits-group-writing">Writing</h2>
            <ul role="list">
            <li><span class="phil-credits-name"><a href="https://ann.example/"><bdi>Ann Writer</bdi></a></span>: <span class="phil-credits-roles">Lead writer, Cartographer</span></li>
            <li><span class="phil-credits-name"><bdi>Léo Trait</bdi></span>: <span class="phil-credits-roles">Editor</span> <span class="phil-credits-note">(chapters 1 to 3)</span></li>
            </ul>
            <h2 id="credits-group-playtesting">Playtesting</h2>
            <ul role="list">
            <li><span class="phil-credits-name"><bdi>Sam Essai</bdi></span></li>
            </ul>
            <h2 id="credits-group-guild">The guild</h2>
            <ul role="list">
            <li><span class="phil-credits-name"><bdi>Kim Merci</bdi></span></li>
            <li><span class="phil-credits-name"><bdi>Studio Boréal</bdi></span>: <span class="phil-credits-roles">Publisher</span></li>
            </ul>
            <h2 id="credits-works-used">Works used</h2>
            <ul role="list">
            <li><bdi>Photo: Zoé / Nord</bdi>. <span class="phil-credits-rights">Reuse terms not stated.</span></li>
            <li><cite><a href="https://maps.example/north"><bdi>The Northern Coast</bdi></a></cite>, <bdi>Map by Zoé Carte.</bdi> <span class="phil-credits-rights">© 2024 <bdi>Zoé Carte</bdi>. Licensed under <a href="https://creativecommons.org/licenses/by-sa/4.0/">CC BY-SA 4.0.</a></span> <span class="phil-credits-changes">Changes: cropped.</span></li>
            <li><bdi>Old font</bdi>. <span class="phil-credits-rights">Public domain. <a href="https://creativecommons.org/publicdomain/zero/1.0/">CC0 1.0.</a> No warranty.</span></li>
            <li><bdi>A poem</bdi>. <span class="phil-credits-rights">© 1999 <bdi>Poet</bdi>. Used with permission.</span></li>
            </ul>
            <h2 id="credits-generative-ai">Use of generative AI</h2>
            <ul role="list">
            <li>Text: made without generative AI</li>
            <li>Images: not declared</li>
            </ul>
            <h2 id="credits-rights">Rights</h2>
            <p>© 2027 <bdi>Ann Writer</bdi>. All rights reserved. Ask before copying.</p>
            </div>

            HTML, new HtmlCredits(Terms::english())->render(Works::full()));
    }

    public function testThePageInFrenchMarksTheOtherLanguages(): void
    {
        $html = new HtmlCredits(Terms::forLocale('fr_CA'), 3, 'c2')->render(Works::full());

        self::assertStringContainsString('<h3 id="c2-group-writing">Écriture</h3>', $html);
        self::assertStringContainsString("</span>\u{00A0}: <span class=\"phil-credits-roles\"><span lang=\"en\">Lead writer</span>, Cartographie</span>", $html);
        self::assertStringContainsString('Domaine public. <a href="https://creativecommons.org/publicdomain/zero/1.0/">CC0 1.0.</a> <span lang="en">No warranty.</span></span>', $html);
        self::assertStringContainsString('(chapitres 1 à 3)', $html);
        self::assertStringContainsString("Modifications\u{00A0}: recadrée.", $html);
        self::assertStringContainsString("Texte\u{00A0}: sans IA générative", $html);
        self::assertSame(2, substr_count($html, 'lang='));
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function levels(): iterable
    {
        yield '1' => [1, false];
        yield '2' => [2, true];
        yield '6' => [6, true];
        yield '7' => [7, false];
    }

    #[DataProvider('levels')]
    public function testTheHeadingLevel(int $level, bool $valid): void
    {
        if (!$valid) {
            self::assertInvalid('the heading level is not from 2 to 6', static fn (): HtmlCredits => new HtmlCredits(Terms::english(), $level));

            return;
        }

        self::assertStringContainsString(\sprintf('<h%1$d id="credits-rights">Rights</h%1$d>', $level), new HtmlCredits(Terms::english(), $level)->render(Credits::of()));
    }

    public function testThePrefixIsAnId(): void
    {
        self::assertInvalid('the prefix of the ids is not an id of letters, digits, dots, dashes and underscores, 64 at most', static fn (): HtmlCredits => new HtmlCredits(Terms::english(), idPrefix: '"><script>'));
    }

    public function testWhatIsEmptyIsLeftOut(): void
    {
        $credits = Credits::of(null, [CreditGroup::standard(StandardGroup::Writing)], [], CreationDisclosure::of());

        self::assertSame("<div class=\"phil-credits\">\n<h2 id=\"credits-rights\">Rights</h2>\n<p>Reuse terms not stated.</p>\n</div>\n", new HtmlCredits(Terms::english())->render($credits));
        self::assertStringNotContainsString('generative-ai', new HtmlCredits(Terms::english())->render(Credits::of()));
    }

    public function testEveryTextAndAddressIsEscaped(): void
    {
        $bad = '<script>"\'&';
        $text = LocalizedText::of(['de' => $bad]);
        $url = 'https://a.example/?a=1&b="\'<x>';
        $rights = Rights::licensed(License::of($bad, $url), $bad, 2020, $text);
        $credits = Credits::of(
            $rights,
            [CreditGroup::of('a', $text, [Credit::of(Contributor::person($bad, url: $url), [Role::named($text), Relator::Author], $text)])],
            [Attribution::of('a', $bad, $rights, $bad, $url, $text), Attribution::of('b', $bad, $rights, null, $url)],
        );

        $html = new HtmlCredits(Terms::english())->render($credits);
        $document = HTMLDocument::createFromString('<!DOCTYPE html><html><head><title>x</title></head><body>'.$html.'</body></html>');

        self::assertStringNotContainsString('<script', $html);
        self::assertSame(0, $document->querySelectorAll('script, x')->length);
        self::assertSame(17, substr_count($html, '&lt;script&gt;&quot;&apos;&amp;'));

        $links = $document->querySelectorAll('a');
        self::assertSame(6, $links->length);

        foreach ($links as $link) {
            self::assertSame('https://a.example/?a=1&b=%22%27%3Cx%3E', $link->getAttribute('href'));
        }
    }

    public function testAHolderInAnotherDirectionIsIsolated(): void
    {
        $html = new HtmlCredits(Terms::english())->render(Credits::of(Rights::reserved('دار الشمال', 2027)));

        self::assertStringContainsString('<p>© 2027 <bdi>دار الشمال</bdi>. All rights reserved.</p>', $html);
        self::assertStringContainsString('<p>© 2027 <bdi>2027</bdi>. All rights reserved.</p>', new HtmlCredits(Terms::english())->render(Credits::of(Rights::reserved('2027', 2027))));
        self::assertStringContainsString('<p>© <bdi>Ann Inc.</bdi> All rights reserved.</p>', new HtmlCredits(Terms::english())->render(Credits::of(Rights::reserved('Ann Inc.'))));
    }

    public function testEachUseOfGenerativeAi(): void
    {
        $page = static fn (DigitalSourceType $type): string => new HtmlCredits(Terms::english())->render(
            Credits::of(disclosure: CreationDisclosure::of(Part::Text)->declare(Part::Text, $type)),
        );

        self::assertStringContainsString('<li>Text: made with generative AI</li>', $page(DigitalSourceType::TrainedAlgorithmicMedia));
        self::assertStringContainsString('<li>Text: made in part with generative AI</li>', $page(DigitalSourceType::CompositeWithTrainedAlgorithmicMedia));
    }
}
