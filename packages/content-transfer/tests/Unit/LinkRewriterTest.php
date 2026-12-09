<?php

declare(strict_types=1);

namespace Phil\ContentTransfer\Tests\Unit;

use Phil\ContentTransfer\LinkRewriter;
use Phil\ContentTransfer\Origin;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LinkRewriter::class)]
#[CoversClass(Origin::class)]
final class LinkRewriterTest extends TestCase
{
    private LinkRewriter $rewriter;

    /**
     * @var array<string, string>
     */
    private array $targets = [
        'https://site.example/p/1' => 'https://target.example/page/t1',
        'https://site.example' => 'https://target.example/',
        'https://cdn.site.example/up/a.png' => 'https://target.example/media/t2',
    ];

    protected function setUp(): void
    {
        $this->rewriter = new LinkRewriter(new Origin('site', ['https://site.example', 'https://cdn.site.example/up']));
    }

    /**
     * @return iterable<string, array{string, string, list<string>}>
     */
    public static function texts(): iterable
    {
        yield 'HTML' => ['<a href="https://site.example/p/1">un</a>', '<a href="https://target.example/page/t1">un</a>', []];
        yield 'Markdown' => ['[un](https://site.example/p/1) ![](https://cdn.site.example/up/a.png)', '[un](https://target.example/page/t1) ![](https://target.example/media/t2)', []];
        yield 'a trailing slash' => ['https://site.example/p/1/', 'https://target.example/page/t1', []];
        yield 'any case in the host' => ['HTTPS://Site.Example/p/1', 'https://target.example/page/t1', []];
        yield 'a query and a fragment kept' => ['https://site.example/p/1?x=2#y', 'https://target.example/page/t1?x=2#y', []];
        yield 'a fragment kept' => ['https://site.example/p/1#y', 'https://target.example/page/t1#y', []];
        yield 'the end of a sentence' => ['Voir https://site.example/p/1. Ou https://site.example/p/1: ou https://site.example/p/1!', 'Voir https://target.example/page/t1. Ou https://target.example/page/t1: ou https://target.example/page/t1!', []];
        yield 'the home page' => ['https://site.example et https://site.example/', 'https://target.example/ et https://target.example/', []];
        yield 'a longer path is another page' => ['https://site.example/p/10', 'https://site.example/p/10', ['https://site.example/p/10']];
        yield 'a page under it is another page' => ['https://site.example/p/1/edit', 'https://site.example/p/1/edit', ['https://site.example/p/1/edit']];
        yield 'another site' => ['https://site.example.org/p/1 https://autre.example/p/1', 'https://site.example.org/p/1 https://autre.example/p/1', []];
        yield 'a look-alike host' => ['https://siteXexample/p/1 https://site-example/p/1', 'https://siteXexample/p/1 https://site-example/p/1', []];
        yield 'another port' => ['https://site.example:8443/p/1', 'https://site.example:8443/p/1', []];
        yield 'an address with no target, once' => ['https://site.example/p/2, https://site.example/p/2.', 'https://site.example/p/2, https://site.example/p/2.', ['https://site.example/p/2']];
        yield 'outside the media base' => ['https://cdn.site.example/other.png', 'https://cdn.site.example/other.png', []];
        yield 'no address' => ['Rien ici.', 'Rien ici.', []];
        yield 'not UTF-8' => ["\xFF https://site.example/p/1", "\xFF https://target.example/page/t1", []];
    }

    /**
     * @param list<string> $remaining
     */
    #[DataProvider('texts')]
    public function testAddressesOfTheSourceSiteAreRewrittenOrReported(string $text, string $expected, array $remaining): void
    {
        self::assertSame([$expected, $remaining], $this->rewriter->rewrite($text, $this->targets));
    }

    public function testAnEscapedAddressIsComparedByItsKey(): void
    {
        $rewriter = new LinkRewriter(new Origin('site', ['https://site.example']));

        self::assertSame(['https://target.example/x', []], $rewriter->rewrite('https://site.example/caf%C3%A9', ['https://site.example/caf%C3%A9' => 'https://target.example/x']));
        self::assertSame(['https://target.example/x', []], $rewriter->rewrite('https://site.example/a/../caf%C3%A9', ['https://site.example/caf%C3%A9' => 'https://target.example/x']));
    }

    public function testFieldsAreRewrittenAtAnyDepthButNotTheirKeys(): void
    {
        $fields = [
            'body' => 'https://site.example/p/1 https://site.example/p/2',
            'blocks' => [['https://site.example/p/1' => 'https://site.example/p/3'], 'https://site.example/p/2'],
            'count' => 3,
            'none' => null,
        ];

        self::assertSame([[
            'body' => 'https://target.example/page/t1 https://site.example/p/2',
            'blocks' => [['https://site.example/p/1' => 'https://site.example/p/3'], 'https://site.example/p/2'],
            'count' => 3,
            'none' => null,
        ], ['https://site.example/p/2', 'https://site.example/p/3']], $this->rewriter->rewriteFields($fields, $this->targets));
    }
}
