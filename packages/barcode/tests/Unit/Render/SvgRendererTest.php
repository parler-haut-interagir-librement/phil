<?php

declare(strict_types=1);

namespace Phil\Barcode\Tests\Unit\Render;

use DOMDocument;
use DOMXPath;
use Phil\Barcode\Barcode;
use Phil\Barcode\Render\RenderOptions;
use Phil\Barcode\Render\SvgRenderer;
use Phil\Barcode\Symbology;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SvgRenderer::class)]
final class SvgRendererTest extends TestCase
{
    public function testAnEan13IsSizedInMillimetresWithItsGuardsAndLegend(): void
    {
        $svg = new SvgRenderer()->render(Barcode::of(Symbology::Ean13, '4006381333931'));
        $xpath = $this->xpath($svg);

        self::assertSame('37.29mm', $xpath->evaluate('string(/s:svg/@width)'));
        self::assertSame('26.149mm', $xpath->evaluate('string(/s:svg/@height)'));
        self::assertSame('0 0 37.29 26.149', $xpath->evaluate('string(/s:svg/@viewBox)'));
        self::assertSame('img', $xpath->evaluate('string(/s:svg/@role)'));
        self::assertSame('EAN-13 4006381333931', $xpath->evaluate('string(/s:svg/s:title)'));
        self::assertSame('#ffffff', $xpath->evaluate('string(/s:svg/s:rect/@fill)'));
        self::assertSame(13.0, $xpath->evaluate('count(//s:text)'));
        self::assertSame('4', $xpath->evaluate('string(//s:text[1])'));
        self::assertSame('1.65', $xpath->evaluate('string(//s:text[1]/@x)'));
        self::assertSame('25.489', $xpath->evaluate('string(//s:text[1]/@y)'));
        self::assertSame('2.64', $xpath->evaluate('string(//s:g/@font-size)'));
        // The first guard bar reaches into the legend, the first bar of a digit does not.
        self::assertStringStartsWith('M3.63 0h0.33v24.499h-0.33zM4.29 0h0.33v24.499h-0.33zM5.61 0h0.66v22.849h-0.66z', $this->text($xpath, 'string(/s:svg/s:path/@d)'));
    }

    public function testEveryDarkRunIsARectangle(): void
    {
        $code = Barcode::of(Symbology::Code128, 'PHIL-42');
        $d = $this->text($this->xpath(new SvgRenderer(new RenderOptions(1.0, 10.0, 0, false))->render($code)), 'string(/s:svg/s:path/@d)');
        preg_match_all('/M(\d+) 0h(\d+)v10h-\2z/', $d, $rects, \PREG_SET_ORDER);
        $modules = str_repeat('0', $code->width());

        foreach ($rects as [, $x, $w]) {
            $modules = substr_replace($modules, str_repeat('1', (int) $w), (int) $x, (int) $w);
        }

        self::assertSame($code->modules, $modules);
        self::assertSame(\strlen($d), \strlen(implode('', array_column($rects, 0))));
    }

    public function testWithoutTheLegendNoTextIsDrawnAndNoGuardReachesDown(): void
    {
        $svg = new SvgRenderer(new RenderOptions(text: false))->render(Barcode::of(Symbology::Ean13, '4006381333931'));

        self::assertStringNotContainsString('<text', $svg);
        self::assertStringNotContainsString('<g', $svg);
        self::assertStringNotContainsString('24.499', $svg);
        self::assertStringContainsString('height="22.849mm"', $svg);
    }

    public function testACode128HasNoGuardsBelowItsBars(): void
    {
        $svg = new SvgRenderer(new RenderOptions(0.5, 10.0))->render(Barcode::of(Symbology::Code128, 'A'));

        self::assertStringNotContainsString('v12.5h', $svg);
        self::assertStringContainsString('v10h', $svg);
    }

    public function testTheIsbnLineIsAboveTheBars(): void
    {
        $svg = new SvgRenderer(new RenderOptions(fontSize: 2.0))->render(Barcode::of(Symbology::Isbn10, '0306406152'));
        $xpath = $this->xpath($svg);

        self::assertSame('ISBN 0306406152', $xpath->evaluate('string(//s:text[1])'));
        self::assertSame('2', $xpath->evaluate('string(//s:text[1]/@y)'));
        self::assertSame('19.305', $xpath->evaluate('string(//s:text[1]/@x)'));
        self::assertSame('27.349', $xpath->evaluate('string(//s:text[2]/@y)'));
        self::assertSame('ISBN 0306406152', $xpath->evaluate('string(/s:svg/s:title)'));
        self::assertStringStartsWith('M3.63 2.5h', $this->text($xpath, 'string(/s:svg/s:path/@d)'));
    }

    public function testTheTitleAndColoursAreTheCallers(): void
    {
        $svg = new SvgRenderer(new RenderOptions(dark: '#123456', light: '#abcdef'))->render(Barcode::of(Symbology::Ean8, '96385074'), "Rice <1 kg> & \"co\"\x01");
        $xpath = $this->xpath($svg);

        self::assertSame('Rice <1 kg> & "co" ', $xpath->evaluate('string(/s:svg/s:title)'));
        self::assertStringContainsString('&lt;1 kg&gt; &amp; &quot;co&quot;', $svg);
        self::assertSame('#abcdef', $xpath->evaluate('string(/s:svg/s:rect/@fill)'));
        self::assertSame('#123456', $xpath->evaluate('string(/s:svg/s:path/@fill)'));
        self::assertSame('#123456', $xpath->evaluate('string(//s:g/@fill)'));
    }

    public function testTheLegendOfAGs1128IsEscaped(): void
    {
        $svg = new SvgRenderer()->render(Barcode::of(Symbology::Gs1128, '(10)A<&>"\''));

        self::assertStringContainsString('(10)A&lt;&amp;&gt;&quot;&apos;</text>', $svg);
        self::assertSame('(10)A<&>"\'', $this->xpath($svg)->evaluate('string(//s:text)'));
    }

    public function testAQuietZoneOfZeroStartsTheBarsAtTheEdge(): void
    {
        $svg = new SvgRenderer(new RenderOptions(1.0, 10.0, 0, false))->render(Barcode::of(Symbology::Ean8, '96385074'));

        self::assertStringContainsString('viewBox="0 0 67 10"', $svg);
        self::assertStringContainsString('d="M0 0h1v10h-1z', $svg);
    }

    private function text(DOMXPath $xpath, string $expression): string
    {
        $text = $xpath->evaluate($expression);
        self::assertIsString($text);

        return $text;
    }

    private function xpath(string $svg): DOMXPath
    {
        self::assertNotSame('', $svg);
        $document = new DOMDocument();
        self::assertTrue($document->loadXML($svg));
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('s', 'http://www.w3.org/2000/svg');

        return $xpath;
    }

    public function testTheWholeDocumentOfACode128(): void
    {
        self::assertSame(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 10" width="24mm" height="10mm" role="img" shape-rendering="crispEdges">'
            .'<title>Code 128 A</title><rect width="24" height="10" fill="#ffffff"/>'
            .'<path fill="#000000" d="M0.5 0h1v5h-1zM2 0h0.5v5h-0.5zM3.5 0h0.5v5h-0.5zM6 0h0.5v5h-0.5zM7 0h0.5v5h-0.5zM9 0h1v5h-1zM11.5 0h0.5v5h-0.5zM13.5 0h0.5v5h-0.5zM14.5 0h1v5h-1zM17 0h1v5h-1zM19.5 0h1.5v5h-1.5zM21.5 0h0.5v5h-0.5zM22.5 0h1v5h-1z"/>'
            .'<g fill="#000000" font-family="ui-monospace, monospace" font-size="4" text-anchor="middle"><text x="12" y="9">A</text></g></svg>',
            new SvgRenderer(new RenderOptions(0.5, 5.0, 1))->render(Barcode::of(Symbology::Code128, 'A')),
        );
    }
}
