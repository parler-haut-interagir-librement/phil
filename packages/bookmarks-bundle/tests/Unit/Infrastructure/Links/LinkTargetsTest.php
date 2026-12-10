<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Tests\Unit\Infrastructure\Links;

use Phil\BookmarksBundle\Domain\ValueObject\Target;
use Phil\BookmarksBundle\Infrastructure\Links\LinkTargets;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LinkTargets::class)]
final class LinkTargetsTest extends TestCase
{
    public function testAWebAddressIsItsOwnTarget(): void
    {
        $links = new LinkTargets();

        self::assertEquals(new Target('link', 'https://example.org/a?b=c#d'), $links->targetOf('https://example.org/a?b=c#d'));
        self::assertEquals(new Target('link', 'HTTP://example.org'), $links->targetOf('HTTP://example.org'));
        self::assertEquals(new Target('link', 'http://x'.str_repeat('a', 183)), $links->targetOf('http://x'.str_repeat('a', 183)));
        self::assertEquals(new Target('link', 'https://example.org/ā'), $links->targetOf('https://example.org/ā'));
    }

    public function testEveryOtherAddressHasNone(): void
    {
        $links = new LinkTargets();

        foreach (['mailto:ana@example.org', 'javascript:alert(1)', 'ftp://example.org/', 'https://', 'https:///path', '//example.org/', 'xhttps://example.org/', 'https://example.org/a b', "https://example.org/\u{00A0}", "https://example.org/\x01", 'http://x'.str_repeat('a', 184), ' https://example.org/', "https://example.org/\xff"] as $url) {
            self::assertNull($links->targetOf($url), $url);
        }
    }

    public function testTheAddressOfALinkIsItsIdentifier(): void
    {
        $links = new LinkTargets();

        self::assertSame('https://example.org/', $links->urlOf(new Target('link', 'https://example.org/')));
        self::assertNull($links->urlOf(new Target('lesson', 'https://example.org/')));
    }
}
