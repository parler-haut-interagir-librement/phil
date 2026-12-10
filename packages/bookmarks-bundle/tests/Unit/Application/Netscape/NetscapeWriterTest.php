<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Tests\Unit\Application\Netscape;

use DateTimeImmutable;
use Phil\BookmarksBundle\Application\Netscape\NetscapeEntry;
use Phil\BookmarksBundle\Application\Netscape\NetscapeReader;
use Phil\BookmarksBundle\Application\Netscape\NetscapeWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(NetscapeWriter::class)]
final class NetscapeWriterTest extends TestCase
{
    public function testTheFoldersOpenAndCloseAsThePathChanges(): void
    {
        $html = new NetscapeWriter()->write([
            new NetscapeEntry('https://example.org/a', 'A', '', ['One', 'Two']),
            new NetscapeEntry('https://example.org/b', 'B', '', ['One', 'Three']),
            new NetscapeEntry('https://example.org/c', 'C', '', ['One']),
            new NetscapeEntry('https://example.org/d', 'D', "Two\nlines", [], new DateTimeImmutable('@1700000000'), true, ['x', 'y']),
            new NetscapeEntry('https://example.org/e', 'E', '', ['Four'], null, false),
        ], 'Ana & co');

        self::assertSame(<<<'HTML'
            <!DOCTYPE NETSCAPE-Bookmark-file-1>
            <!-- This is an automatically generated file.
                 It will be read and overwritten.
                 DO NOT EDIT! -->
            <META HTTP-EQUIV="Content-Type" CONTENT="text/html; charset=UTF-8">
            <TITLE>Ana &amp; co</TITLE>
            <H1>Ana &amp; co</H1>
            <DL><p>
                <DT><H3>One</H3>
                <DL><p>
                    <DT><H3>Two</H3>
                    <DL><p>
                        <DT><A HREF="https://example.org/a">A</A>
                    </DL><p>
                    <DT><H3>Three</H3>
                    <DL><p>
                        <DT><A HREF="https://example.org/b">B</A>
                    </DL><p>
                    <DT><A HREF="https://example.org/c">C</A>
                </DL><p>
                <DT><A HREF="https://example.org/d" ADD_DATE="1700000000" PRIVATE="1" TAGS="x,y">D</A>
                <DD>Two
            lines
                <DT><H3>Four</H3>
                <DL><p>
                    <DT><A HREF="https://example.org/e" PRIVATE="0">E</A>
                </DL><p>
            </DL><p>

            HTML, $html);
    }

    public function testNothingWrittenClosesItsTag(): void
    {
        $entry = new NetscapeEntry('https://example.org/?a=1&b="2"', '</A><script>x</script>', "<DT><A HREF='x'>forged</A>\n</DL>", ["</H3>'"], null, null, ['"t"']);
        $html = new NetscapeWriter()->write([$entry]);

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('HREF="https://example.org/?a=1&amp;b=&quot;2&quot;"', $html);
        self::assertEquals([$entry], new NetscapeReader()->read($html));
    }

    public function testTheTextIsEscapedAsHtml5AndInvalidUtf8Replaced(): void
    {
        $html = new NetscapeWriter()->write([new NetscapeEntry('https://example.org/', "Ana's \xff")]);

        self::assertStringContainsString(">Ana&apos;s \u{FFFD}</A>", $html);
    }

    public function testAnEmptyFileHoldsItsListOnly(): void
    {
        self::assertStringEndsWith("<TITLE>Bookmarks</TITLE>\n<H1>Bookmarks</H1>\n<DL><p>\n</DL><p>\n", new NetscapeWriter()->write([]));
    }
}
