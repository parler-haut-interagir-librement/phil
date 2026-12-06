<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Application\Linking;

use Phil\WikiBundle\Application\Linking\HtmlRuns;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(HtmlRuns::class)]
final class HtmlRunsTest extends TestCase
{
    public function testTheRunsOutsideTagsLinksAndCode(): void
    {
        $html = 'Hello <b>bold</b> <a href="x">link <i>it</i></a> and <code>code</code> [[Wiki]] <!-- c --> end';

        self::assertSame([[0, 'Hello '], [9, 'bold'], [17, ' '], [48, ' and '], [70, ' '], [79, ' '], [90, ' end']], HtmlRuns::of($html));
        self::assertSame([[0, 'Hello '], [9, 'bold'], [17, ' '], [48, ' and '], [70, ' '], [71, '[[Wiki]]'], [79, ' '], [90, ' end']], HtmlRuns::of($html, true));
    }

    public function testNestedSkippedElementsAndSelfClosingOnes(): void
    {
        self::assertSame([[0, 'a'], [5, 'b'], [37, 'c']], HtmlRuns::of('a<br>b<pre><code>x</code> y</pre><a/>c'));
        self::assertSame([[0, 'x']], HtmlRuns::of('x</a>'));
        self::assertSame([[4, 'y']], HtmlRuns::of('</a>y'));
        self::assertSame([], HtmlRuns::of('<code>[[Wiki]]</code>', true));
        self::assertSame([], HtmlRuns::of(''));
        self::assertSame([[0, 'plain']], HtmlRuns::of('plain'));
        self::assertSame([[0, 'a'], [20, 'b']], HtmlRuns::of('a<A HREF="x">in</A >b'));
    }
}
