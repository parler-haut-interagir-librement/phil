<?php

declare(strict_types=1);

namespace Phil\Markup\Tests\Unit\Reader;

use Phil\Markup\Reader\Html\HtmlReader;
use Phil\Markup\Reader\Html\Walker;
use Phil\Markup\Reader\Loss;
use Phil\Markup\Reader\LossReason;
use Phil\Markup\Reader\Markdown\Context;
use Phil\Ujo\Html\HtmlRenderer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(HtmlReader::class)]
#[CoversClass(Walker::class)]
#[CoversClass(Loss::class)]
#[CoversClass(Context::class)]
final class HtmlReaderAddressesTest extends TestCase
{
    private const string ARTICLE = '<p><a href="programme.pdf">Programme</a> et <img src="images/affiche.jpg" alt="Affiche"></p>';

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function bases(): iterable
    {
        yield 'base' => ['<base href="https://revue.example/dossiers/hiver/">', 'https://revue.example/dossiers/hiver/'];
        yield 'canonical address' => ['<link rel="canonical" href="https://revue.example/dossiers/hiver/article">', 'https://revue.example/dossiers/hiver/'];
        yield 'canonical among other relations' => ['<link rel="alternate CANONICAL" href="https://revue.example/dossiers/hiver/">', 'https://revue.example/dossiers/hiver/'];
        yield 'base before canonical address' => ['<link rel="canonical" href="https://autre.example/a/"><base href="https://revue.example/dossiers/hiver/">', 'https://revue.example/dossiers/hiver/'];
        yield 'relative base against the canonical address' => ['<link rel="canonical" href="https://revue.example/dossiers/"><base href="hiver/">', 'https://revue.example/dossiers/hiver/'];
        yield 'empty base' => ['<link rel="canonical" href="https://revue.example/dossiers/hiver/"><base href="">', 'https://revue.example/dossiers/hiver/'];
        yield 'base of another scheme' => ['<link rel="canonical" href="https://revue.example/dossiers/hiver/"><base href="ftp://revue.example/">', 'https://revue.example/dossiers/hiver/'];
        yield 'base without its address' => ['<base target="_blank"><link rel="canonical" href="https://revue.example/dossiers/hiver/">', 'https://revue.example/dossiers/hiver/'];
    }

    #[DataProvider('bases')]
    public function testRelativeAddressesAreResolvedAgainstTheBaseOfThePage(string $head, string $base): void
    {
        $html = $this->html('<html><head>'.$head.'</head><body>'.self::ARTICLE.'</body></html>');

        self::assertStringContainsString('href="'.$base.'programme.pdf"', $html);
        self::assertStringContainsString('src="'.$base.'images/affiche.jpg"', $html);
    }

    public function testWithoutABaseAddressesStayAsWritten(): void
    {
        foreach (['', '<base href="dossiers/">', '<base href="ftp://revue.example/">', '<link rel="canonical" href="/hiver/">', '<link rel="alternate" href="https://revue.example/">'] as $head) {
            $html = $this->html('<html><head>'.$head.'</head><body>'.self::ARTICLE.'</body></html>');

            self::assertStringContainsString('href="programme.pdf"', $html, $head);
            self::assertStringContainsString('src="images/affiche.jpg"', $html, $head);
        }
    }

    public function testAnchorsSchemesAndAddressesThatResolveToNoWebAddressStay(): void
    {
        $reading = new HtmlReader()->read('<html><head><base href="https://revue.example/a/"></head><body><h2 id="notes">Notes</h2><p><a href="#notes">n</a> <a href="mailto:redaction@revue.example">m</a> <a href="//localhost/x">l</a> <a href="javascript:x">j</a> <a href="https://autre.example/b">b</a> <a href="/apropos">p</a> <a href=" c ">c</a> <a href="docs/v2:final.pdf">v</a></p></body></html>');
        $html = HtmlRenderer::default()->render($reading->document);

        self::assertStringContainsString('<a href="#notes">n</a>', $html);
        self::assertStringContainsString('<a href="mailto:redaction@revue.example">m</a>', $html);
        self::assertStringContainsString('</a> l j <a', $html);
        self::assertStringContainsString('<a href="https://autre.example/b">b</a>', $html);
        self::assertStringContainsString('<a href="https://revue.example/apropos">p</a>', $html);
        self::assertStringContainsString('<a href="https://revue.example/a/c">c</a>', $html);
        self::assertStringContainsString('<a href="https://revue.example/a/docs/v2:final.pdf">v</a>', $html);
        self::assertSame([LossReason::RefusedScheme, LossReason::RefusedScheme], array_map(static fn (Loss $loss): LossReason => $loss->reason, $reading->losses));
    }

    public function testFilesPlayersAndFramesAreResolvedToo(): void
    {
        $html = $this->html('<html><head><base href="https://revue.example/a/"></head><body><p><a href="docs/guide.pdf" download>Guide</a></p><video src="v.mp4" poster="p.jpg" controls><source src="v.webm" type="video/webm"><track src="fr.vtt" srclang="fr"></video><iframe src="//www.youtube.com/embed/dQw4w9WgXcQ"></iframe></body></html>');

        foreach (['https://revue.example/a/docs/guide.pdf', 'https://revue.example/a/v.mp4', 'https://revue.example/a/p.jpg', 'https://revue.example/a/v.webm', 'https://revue.example/a/fr.vtt', 'https://www.youtube.com/embed/dQw4w9WgXcQ'] as $address) {
            self::assertStringContainsString($address, $html);
        }
    }

    public function testThePrintFallbackOfAFigureIsResolved(): void
    {
        $reading = new HtmlReader()->read('<html><head><base href="https://revue.example/a/"></head><body><figure class="ujo-video"><video src="v.mp4" controls></video><a class="ujo-print-fallback" href="v.mp4"><img src="p.jpg" alt=""></a></figure></body></html>');

        self::assertSame('https://revue.example/a/p.jpg', $reading->document->blocks[0]->data['poster'] ?? null);
    }

    /**
     * @return iterable<string, array{string, string, string|null}>
     */
    public static function anchors(): iterable
    {
        yield 'a letter left out' => ['billeterie', '<h2 id="billetterie">Billetterie</h2>', 'billetterie'];
        yield 'nothing alike' => ['horaire', '<h2 id="billetterie">Billetterie</h2>', null];
        yield 'a similarity of 0.7' => ['abcdefghij', '<h2 id="abcdefgxyz">x</h2>', 'abcdefgxyz'];
        yield 'a similarity of 0.6' => ['abcdefghij', '<h2 id="abcdefwxyz">x</h2>', null];
        yield 'a similarity of 0.64' => ['abcdefghijk', '<h2 id="abcdefgwxyz">x</h2>', null];
        yield 'after an identifier of another length' => ['billeterie', '<h2 id="programme-complet-de-la-saison">x</h2><h2 id="billetterie">y</h2>', 'billetterie'];
        yield 'the most alike' => ['abcdefghij', '<h2 id="abcdefgxyz">x</h2><h2 id="abcdefghix">y</h2><h2 id="abcdefghyz">z</h2>', 'abcdefghix'];
        yield 'the first on a tie' => ['abcdefghij', '<h2 id="abcdefghiz">x</h2><h2 id="abcdefghiy">y</h2>', 'abcdefghiz'];
        yield 'a longer identifier' => ['abcdefg', '<h2 id="abcdefghij">x</h2>', 'abcdefghij'];
        yield 'an identifier too long' => ['abcdefg', '<h2 id="abcdefghijk">x</h2>', null];
        yield 'a shorter identifier' => ['abcdefghij', '<h2 id="abcdefg">x</h2>', 'abcdefg'];
        yield 'an identifier too short' => ['abcdefghijk', '<h2 id="abcdefg">x</h2>', null];
        yield 'an empty anchor' => ['', '<h2 id="a">x</h2>', null];
        yield 'an anchor of 255 bytes' => [str_repeat('a', 254).'b', '<h2 id="'.str_repeat('a', 255).'">x</h2>', str_repeat('a', 255)];
        yield 'an anchor longer than 255 bytes' => [str_repeat('a', 255).'b', '<h2 id="'.str_repeat('a', 256).'">x</h2>', null];
    }

    #[DataProvider('anchors')]
    public function testAnUnknownAnchorGetsTheClosestOneThePageNames(string $anchor, string $page, ?string $suggestion): void
    {
        $reading = new HtmlReader()->read('<body>'.$page.'<p><a href="#'.$anchor.'">Retour</a></p></body>');

        self::assertSame(LossReason::UnknownAnchor, $reading->losses[0]->reason);
        self::assertSame($suggestion, $reading->losses[0]->suggestion);
    }

    public function testOtherLossesGetNoSuggestion(): void
    {
        $reading = new HtmlReader()->read('<body><h2 id="javascript">x</h2><p><a href="javascript:x">j</a></p></body>');

        self::assertSame(LossReason::RefusedScheme, $reading->losses[0]->reason);
        self::assertNull($reading->losses[0]->suggestion);
    }

    private function html(string $source): string
    {
        return HtmlRenderer::default()->render(new HtmlReader()->read($source)->document);
    }
}
