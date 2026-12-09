<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Unit\Application\Sending;

use Phil\WebmentionBundle\Application\Sending\LinkHeader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(LinkHeader::class)]
final class LinkHeaderTest extends TestCase
{
    /**
     * @param list<string> $targets
     */
    #[TestWith(['<https://endpoint.example/wm>; rel="webmention"', ['https://endpoint.example/wm']])]
    #[TestWith(['<https://endpoint.example/wm>; rel=webmention', ['https://endpoint.example/wm']])]
    #[TestWith(['</wm>;rel="WebMention"', ['/wm']])]
    #[TestWith(['<a>; rel="other webmention", <b>; rel="webmention"', ['a', 'b']])]
    #[TestWith(['<a>; rel="webmention-not", <b>; title="x, y"; rel="webmention"', ['b']])]
    #[TestWith(['<a>; title="rel=webmention", <b>; rel="me"', []])]
    #[TestWith(['<a>; title="x;y"; rel=webmention', ['a']])]
    #[TestWith(['<>; rel="webmention"', ['']])]
    #[TestWith(['<a> ; rel = "webmention"', ['a']])]
    #[TestWith(["<a>;\trel=\twebmention\t", ['a']])]
    #[TestWith(['<a>; rel="me", <b>; rel=webmention;type=x', ['b']])]
    #[TestWith(['<a>; rel=""', []])]
    #[TestWith(['<a>', []])]
    #[TestWith(['<a>; REL=webmention', ['a']])]
    #[TestWith(['<a>, <b>; rel="webmention"', ['b']])]
    #[TestWith(['<a>; title=x, <b>; Rel="webmention"', ['b']])]
    #[TestWith(['https://endpoint.example/; rel="webmention"', []])]
    #[TestWith(['', []])]
    public function testTheWebmentionTargets(string $header, array $targets): void
    {
        self::assertSame($targets, LinkHeader::webmentionTargets($header));
    }
}
