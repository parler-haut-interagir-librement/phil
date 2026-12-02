<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Unit\Application;

use Phil\GlossaryBundle\Application\Rendering\LinkTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LinkTarget::class)]
final class LinkTargetTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, ?string}>
     */
    public static function addresses(): iterable
    {
        yield 'path' => ['/glossary#isbn', '/glossary#isbn'];
        yield 'root' => ['/', '/'];
        yield 'fragment' => ['#isbn', '#isbn'];
        yield 'absolute' => ['https://Example.com/glossary#isbn', 'https://example.com/glossary#isbn'];
        yield 'plain http' => ['http://example.com/', 'http://example.com/'];
        yield 'null' => [null, null];
        yield 'empty' => ['', null];
        yield 'protocol-relative' => ['//evil.example/x', null];
        yield 'backslash' => ['/\\evil.example', null];
        yield 'space' => ['/glossary #isbn', null];
        yield 'tab' => ["/glos\tsary", null];
        yield 'newline' => ["#isbn\n", null];
        yield 'delete character' => ["/a\x7F", null];
        yield 'javascript' => ['javascript:alert(1)', null];
        yield 'data' => ['data:text/html,x', null];
        yield 'relative' => ['glossary#isbn', null];
        yield 'credentials' => ['https://user:pass@example.com/', null];
    }

    #[DataProvider('addresses')]
    public function testTheSafeAddress(?string $url, ?string $expected): void
    {
        self::assertSame($expected, LinkTarget::safe($url));
    }
}
