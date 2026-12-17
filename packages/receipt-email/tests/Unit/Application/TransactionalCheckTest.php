<?php

declare(strict_types=1);

namespace Phil\ReceiptEmail\Tests\Unit\Application;

use Phil\ReceiptEmail\Application\RenderedReceipt;
use Phil\ReceiptEmail\Application\StyleCheck;
use Phil\ReceiptEmail\Application\TransactionalCheck;
use Phil\ReceiptEmail\Domain\Exception\InvalidReceipt;
use Phil\ReceiptEmail\Domain\Exception\NotTransactional;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TransactionalCheck::class)]
#[CoversClass(NotTransactional::class)]
// The tokenizer of StyleCheck is not yet held by these tests to a mutation score: only the list of functions is.
#[CoversMethod(StyleCheck::class, '__construct')]
#[CoversClass(InvalidReceipt::class)]
final class TransactionalCheckTest extends TestCase
{
    public function testAReceiptWithEmbeddedImagesAndPlainLinksPasses(): void
    {
        $html = '<html><head><style>.logo{background:url(cid:logo)} .x{background:url( "CID:mark" )}</style></head><body>'
            .'<img src="cid:logo" alt=""><img src=" CID:mark ">'
            // A cell stands in a table: the parser drops a cell standing alone.
            .'<table><tr><td background="cid:paper" style="background-image:url(\'cid:paper\')">Paid</td></tr></table>'
            .'<a href="https://shop.example/orders/A-1?view=receipt&amp;lang=fr#utm_source=x">Order</a>'
            // A "?" after the "#" starts no query, and an address without "?" has none.
            .'<a href="https://shop.example/orders/A-1#?utm_source=x">Top</a><a href="/utm_source">Path</a>'
            .'<a href="https://shop.example/help?subject=utm&q=gclid">Help</a><a href="mailto:shop@example.com">Write</a>'
            .'<meta name="color-scheme" content="light dark"><meta http-equiv="X-UA-Compatible" content="IE=edge">'
            // An inline SVG refers to its own parts and to embedded images; its links are links.
            .'<svg><defs><linearGradient id="g"/><path id="p" d="M0 0"/></defs><use href="#p"/><use xlink:href=" #p"/>'
            .'<rect fill="url(#g)"/><image href="cid:logo"/><image xlink:href="CID:mark"/><a href="https://shop.example/">'
            .'<text>Shop</text></a><a xlink:href="https://shop.example/help?q=gclid"><text>Help</text></a></svg></body></html>';

        $receipt = new RenderedReceipt('Receipt', '', $html, 'Paid');

        self::assertSame($receipt, new TransactionalCheck()->check($receipt));
    }

    public function testTheStylesOfAReceiptAreReadAsABrowserReadsThem(): void
    {
        $css = '@charset "utf-8"; @media (max-width: 600px) { .a { width: calc(100% - 2px); color: rgb(0 0 0 / 50%) } }'
            .' @font-face { font-family: "Shop"; src: local("Shop"), url(cid:font) format("woff2") }'
            .' .b:not(.c):nth-child(2n) { background: linear-gradient(to right, var(--x), #fff) }'
            .' .c::after { content: "url(https://x.example/p.gif) @import" } /* url(https://x.example/p.gif) @import */'
            .' .d { background: url(\\63 id:escaped), \\75rl(\'cid:quoted\'), url("cid:unclosed\\\n';

        $receipt = new RenderedReceipt('Receipt', '', '<html><head><style>'.$css.'</style></head><body><p style="transform:ROTATE(1deg) ;background:-webkit-linear-gradient(red,blue)">Paid</p></body></html>', 'Paid');

        self::assertSame($receipt, new TransactionalCheck()->check($receipt));
    }

    public function testAReceiptHasAPlainTextPart(): void
    {
        $this->expectException(NotTransactional::class);
        $this->expectExceptionMessageIs('A receipt has a plain-text part beside its HTML.');

        new TransactionalCheck()->check(new RenderedReceipt('Receipt', '', '<p>Paid</p>', " \n\t"));
    }

    public function testTheHtmlIsBounded(): void
    {
        $check = new TransactionalCheck();
        $largest = new RenderedReceipt('Receipt', '', str_pad('<p>', TransactionalCheck::MAX_HTML_BYTES, ' '), 'Paid');
        self::assertSame($largest, $check->check($largest));

        $this->expectExceptionMessageIs('A receipt has at most 2048 KiB of HTML.');

        $check->check(new RenderedReceipt('Receipt', '', str_pad('<p>', TransactionalCheck::MAX_HTML_BYTES + 1, ' '), 'Paid'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refused(): iterable
    {
        $pixel = 'An image of a receipt is embedded and shown as "cid:", never loaded from an address: no tracking pixel.';
        $remote = 'A receipt loads nothing: no script, frame, object, media, linked style sheet, srcset or refresh.';
        $style = 'A style\'s image of a receipt is embedded and shown as "cid:", never loaded from an address: no tracking pixel.';
        $link = 'A link of a receipt carries no tracking parameter.';

        yield 'a tracking pixel' => ['<img src="https://track.example/open.gif?u=42" width="1" height="1">', $pixel];
        yield 'an image without a source' => ['<img alt="">', $pixel];
        yield 'an image as data' => ['<img src="data:image/gif;base64,R0lGOD">', $pixel];
        yield 'an image whose address only contains cid:' => ['<img src="https://x.example/cid:logo">', $pixel];
        yield 'a background' => ['<table background="https://x.example/bg.png"></table>', 'A background of a receipt is embedded and shown as "cid:", never loaded from an address: no tracking pixel.'];
        yield 'a style attribute' => ['<div style="background:url(https://x.example/p.gif)"></div>', $style];
        yield 'a second image of a style' => ['<div style="background:url(cid:a), url(\'//x.example/p.gif\')"></div>', $style];
        yield 'a style element' => ['<style>body{background:url("https://x.example/p.gif")}</style>', $style];
        yield 'an import' => ['<style>@import "https://x.example/a.css";</style>', 'A receipt loads no style sheet: no "@import".'];
        yield 'an import in an attribute' => ['<div style="@IMPORT x"></div>', 'A receipt loads no style sheet: no "@import".'];
        yield 'an escaped url()' => ['<div style="background:u\72l(https://x.example/p.gif)"></div>', $style];
        yield 'a url() escaped from its first letter' => ['<style>body{background:\75 rl("https://x.example/p.gif")}</style>', $style];
        yield 'an escaped address' => ['<div style="background:url(\68ttps://x.example/p.gif)"></div>', $style];
        yield 'a url() split by a comment' => ['<style>body{background:url(cid:a)/**/,url(//x.example/p.gif)}</style>', $style];
        yield 'a url() without a source' => ['<div style="background:url(  )"></div>', $style];
        yield 'a url() holding a comment' => ['<div style="background:url( /* x */ )"></div>', $style];
        yield 'an unclosed url() without a source' => ['<style>body{background:url(</style>', $style];
        yield 'an unclosed string in a url()' => ['<style>body{background:url("https://x.example/p.gif</style>', $style];
        yield 'a bad url()' => ['<div style="background:url(cid:a x)"></div>', $style];
        yield 'a url() with a quote inside' => ['<div style="background:url(cid:a\'b)"></div>', $style];
        yield 'a url() with a parenthesis inside' => ['<div style="background:url(cid:a(b)"></div>', $style];
        yield 'a url() with a control character' => ["<div style=\"background:url(cid:a\x01)\"></div>", $style];
        yield 'a url() with a line break escaped' => ["<div style=\"background:url(cid:a\\\nb)\"></div>", $style];
        yield 'a function in a url()' => ['<div style="background:url(&quot;cid:a&quot; var(--b))"></div>', 'A style of a receipt takes the source of a url() from a string or as written: no "var()" inside.'];
        yield 'an image set' => ['<div style="background-image:image-set(&quot;https://x.example/p.png&quot; 1x)"></div>', 'A style of a receipt calls only CSS functions that load nothing: no "image-set()".'];
        yield 'an escaped image set' => ['<div style="background-image:-webkit-image-s\65t(&quot;https://x.example/p.png&quot; 1x)"></div>', 'A style of a receipt calls only CSS functions that load nothing: no "-webkit-image-set()".'];
        yield 'a source function' => ['<style>body{background:src("https://x.example/p.png")}</style>', 'A style of a receipt calls only CSS functions that load nothing: no "src()".'];
        yield 'an expression' => ['<div style="width:expression(alert(1))"></div>', 'A style of a receipt calls only CSS functions that load nothing: no "expression()".'];
        yield 'an escaped import' => ['<style>@\69mport "https://x.example/a.css";</style>', 'A receipt loads no style sheet: no "@import".'];
        yield 'a namespace' => ['<style>@namespace x url(cid:a);</style>', 'A style of a receipt holds only at-rules that load nothing: no "@namespace".'];
        yield 'a script' => ['<script src="https://x.example/a.js"></script>', $remote];
        yield 'a frame' => ['<iframe src="https://x.example"></iframe>', $remote];
        yield 'an object' => ['<object data="x.swf"></object>', $remote];
        yield 'an embed' => ['<embed src="x.swf">', $remote];
        yield 'a style sheet' => ['<link rel="stylesheet" href="https://x.example/a.css">', $remote];
        yield 'a video' => ['<video poster="https://x.example/p.png"></video>', $remote];
        yield 'an audio' => ['<audio src="a.mp3"></audio>', $remote];
        yield 'a picture' => ['<picture></picture>', $remote];
        yield 'an image button' => ['<form><input type="image" src="x.png"></form>', $remote];
        yield 'a refresh' => ['<meta http-equiv="Refresh" content="0;url=https://x.example">', $remote];
        yield 'a srcset' => ['<img src="cid:logo" srcset="https://x.example/2x.png 2x">', $remote];
        yield 'a campaign link' => ['<a href="https://shop.example/?utm_source=receipt">Shop</a>', $link];
        yield 'a campaign link in uppercase' => ['<a href="https://shop.example/?a=1&UTM_MEDIUM=email">Shop</a>', $link];
        yield 'a bare campaign parameter' => ['<a href="https://shop.example/?utm_">Shop</a>', $link];
        yield 'a click identifier' => ['<a href="https://shop.example/?gclid=abc">Shop</a>', $link];
        yield 'a parameter after a semicolon' => ['<a href="https://shop.example/?a=1;fbclid=abc">Shop</a>', $link];
        yield 'an encoded parameter' => ['<a href="https://shop.example/?%75tm_source=x">Shop</a>', $link];
        yield 'a parameter with spaces' => ['<a href="https://shop.example/?+mc_eid+=x">Shop</a>', $link];
        yield 'a mailer parameter' => ['<a href="https://shop.example/?_hsenc=x#top">Shop</a>', $link];
        yield 'an area' => ['<map><area href="https://shop.example/?mkt_tok=x"></map>', $link];
        yield 'a campaign link of an SVG' => ['<svg><a xlink:href="https://shop.example/?utm_source=x"><text>Shop</text></a></svg>', $link];

        $svg = 'An element of an SVG of a receipt refers to a part of the receipt or to "cid:" only, never to an address.';

        yield 'an image of an SVG' => ['<svg><image href="https://track.example/open.gif"/></svg>', $svg];
        yield 'an image of an SVG by xlink:href' => ['<svg><image xlink:href="https://track.example/open.gif"/></svg>', $svg];
        yield 'an image of an SVG in uppercase' => ['<SVG><IMAGE XLINK:HREF="//track.example/open.gif"/></SVG>', $svg];
        yield 'a use of another document' => ['<svg><use href="https://x.example/sprite.svg#icon"/></svg>', $svg];
        yield 'a filter image' => ['<svg><filter><feImage href="https://x.example/p.png"/></filter></svg>', $svg];
        yield 'a pattern of another document' => ['<svg><pattern xlink:href="https://x.example/p.svg#p"/></svg>', $svg];
        yield 'a relative image of an SVG' => ['<svg><image href="open.gif"/></svg>', $svg];
        yield 'an image of an SVG as data' => ['<svg><image href="data:image/svg+xml,%3Csvg/%3E"/></svg>', $svg];
        yield 'an image of an SVG whose address only contains #' => ['<svg><image href="https://x.example/#a"/></svg>', $svg];
        yield 'an image of an SVG in a foreign object' => ['<svg><foreignObject><div><svg><image href="https://x.example/p.gif"/></svg></div></foreignObject></svg>', $svg];
        yield 'an image of an SVG after a local one' => ['<svg><use href="#p" xlink:href="https://x.example/s.svg#p"/></svg>', $svg];
    }

    #[DataProvider('refused')]
    public function testWhatAReceiptMayNotHoldIsRefused(string $html, string $reason): void
    {
        $this->expectException(NotTransactional::class);
        $this->expectExceptionMessageIs($reason);

        new TransactionalCheck()->check(new RenderedReceipt('Receipt', '', '<html><body>'.$html.'</body></html>', 'Paid'));
    }

    public function testTheCssFunctionsAreStrictByDefaultAndExtendedByTheApplication(): void
    {
        $receipt = new RenderedReceipt('Receipt', '', '<html><body><p style="width:anchor-size(width);color:--Brand(1)">Paid</p></body></html>', 'Paid');

        try {
            new TransactionalCheck()->check($receipt);
            self::fail('A function no one allowed was called.');
        } catch (NotTransactional $notTransactional) {
            self::assertSame('A style of a receipt calls only CSS functions that load nothing: no "anchor-size()".', $notTransactional->getMessage());
        }

        self::assertSame($receipt, new TransactionalCheck(['ANCHOR-SIZE', '--brand'])->check($receipt));
        $this->expectExceptionMessageIs('A style of a receipt calls only CSS functions that load nothing: no "--brand()".');
        new TransactionalCheck(['anchor-size'])->check($receipt);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedFunctions(): iterable
    {
        foreach (['url', 'src', 'image', 'Image-Set', '-webkit-image-set', 'cross-fade', '-webkit-cross-fade', 'element', '-moz-element', 'paint', 'expression'] as $function) {
            yield $function => [$function, \sprintf('A receipt never calls "%s()", which loads or runs.', strtolower($function))];
        }

        foreach (['', 'a b', 'url(', '1x', '---x', 'x:y', "x\n", 'é'] as $name) {
            yield 'not a name: '.json_encode($name) => [$name, \sprintf('"%s" is not the name of a CSS function.', $name)];
        }
    }

    #[DataProvider('refusedFunctions')]
    public function testAnApplicationNeverAllowsAFunctionThatLoads(string $function, string $reason): void
    {
        $this->expectException(InvalidReceipt::class);
        $this->expectExceptionMessageIs($reason);

        new TransactionalCheck(['anchor', $function]);
    }
}
