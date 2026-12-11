<?php

declare(strict_types=1);

namespace Phil\QrMenu\Tests\Unit;

use Phil\QrCode\Content\Url;
use Phil\QrCode\ErrorCorrection;
use Phil\QrCode\QrCode;
use Phil\QrCode\SvgWriter;
use Phil\QrMenu\Exception\InvalidMenu;
use Phil\QrMenu\MenuQr;
use Phil\QrMenu\Spot;
use Phil\QrMenu\Wording;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MenuQr::class)]
final class MenuQrTest extends TestCase
{
    private const string URL = 'https://menu.example.com/m/0123456789abcdef';

    public function testTheCodeIsDrawnAtTheQuartileLevel(): void
    {
        self::assertSame(
            new SvgWriter()->write(QrCode::encode(new Url(self::URL), ErrorCorrection::Quartile)),
            new MenuQr()->svg(self::URL),
        );
    }

    public function testTheWriterAndTheLevelMayBeGiven(): void
    {
        $writer = new SvgWriter(quietZone: 2, size: 200);

        self::assertSame(
            $writer->write(QrCode::encode(new Url(self::URL), ErrorCorrection::High)),
            new MenuQr($writer, ErrorCorrection::High)->svg(self::URL),
        );
    }

    public function testTheCardShowsTheCodeTheSpotAndTheAddress(): void
    {
        $spot = new Spot('0123456789abcdef', "Table <4> 'A'");

        self::assertSame(
            '<figure class="qr-menu-card">'.new MenuQr()->svg(self::URL).'<figcaption>'
            .'<span class="qr-menu-card-spot">Table &lt;4&gt; &apos;A&apos;</span> '
            .'<span class="qr-menu-card-hint">Scan to read the menu, or open</span> '
            .'<a class="qr-menu-card-url" href="https://menu.example.com/m/0123456789abcdef">menu.example.com/m/0123456789abcdef</a>'
            .'</figcaption></figure>',
            new MenuQr()->card($spot, 'https://menu.example.com/m/'),
        );
    }

    public function testTheCardTakesTheWordsGivenAndEscapesTheAddress(): void
    {
        $card = new MenuQr()->card(new Spot('0123456789abcdef', 'Table 4'), 'http://example.com/a&"b', Wording::french());

        self::assertStringContainsString('<span class="qr-menu-card-hint">Balayez pour lire le menu, ou ouvrez</span>', $card);
        self::assertStringContainsString('<a class="qr-menu-card-url" href="http://example.com/a&amp;&quot;b/0123456789abcdef">example.com/a&amp;&quot;b/0123456789abcdef</a>', $card);
    }

    public function testOnlyTheLeadingSchemeIsLeftOut(): void
    {
        $card = new MenuQr()->card(new Spot('0123456789abcdef', 'Table 4'), 'https://example.com/https://a');

        self::assertStringContainsString('>example.com/https://a/0123456789abcdef</a>', $card);
    }

    public function testABadBaseIsRefused(): void
    {
        $this->expectException(InvalidMenu::class);

        new MenuQr()->card(new Spot('0123456789abcdef', 'Table 4'), 'javascript:alert(1)');
    }
}
