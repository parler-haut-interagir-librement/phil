<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Tests\Unit\Application\Netscape;

use DateTimeImmutable;
use Phil\BookmarksBundle\Application\Netscape\NetscapeEntry;
use Phil\BookmarksBundle\Application\Netscape\NetscapeReader;
use Phil\BookmarksBundle\Domain\Exception\InvalidBookmark;
use Phil\BookmarksBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(NetscapeReader::class)]
#[CoversClass(NetscapeEntry::class)]
final class NetscapeReaderTest extends TestCase
{
    use AssertsThrown;

    private const string FIREFOX = <<<'HTML'
        <!DOCTYPE NETSCAPE-Bookmark-file-1>
        <META HTTP-EQUIV="Content-Type" CONTENT="text/html; charset=UTF-8">
        <TITLE>Bookmarks</TITLE>
        <H1>Bookmarks Menu</H1>
        <DL><p>
            <DT><H3 ADD_DATE="1600000000">Courses</H3>
            <DD>The folder's own description, never a link's note.
            <DL><p>
                <DT><A HREF="https://example.org/programme/2025" ADD_DATE="1700000000" PRIVATE="1" TAGS="school, 2025,,">Programme</A>
                <DD>First paragraph of the note.

        Second paragraph, right before the next link.
                <DT><A HREF="https://example.org/programme/2026" ADD_DATE="1700000100">Programme</A>
                <DT><H3>Sub &amp; folder</H3>
                <DL><p>
                    <DT><A HREF="https://example.org/deep?a=1&amp;b=2" PRIVATE="0">Deep <b>link</b></A>
                    <DD>Line one<BR>line two
                </DL><p>
                <DT><A HREF="https://example.org/back">Back in Courses</A>
            </DL><p>
            <HR>
            <DT><A HREF='https://example.org/top' add_date=1700000200>   Top
               level   </A>
            <DD>Last note, up to the end of its folder
        </DL><p>
        HTML;

    public function testTheLinksComeInTheirOrderWithTheirNotesFoldersAndDates(): void
    {
        $entries = new NetscapeReader()->read(self::FIREFOX);

        self::assertCount(5, $entries);
        self::assertEquals(new NetscapeEntry(
            'https://example.org/programme/2025',
            'Programme',
            "First paragraph of the note.\n\nSecond paragraph, right before the next link.",
            ['Courses'],
            new DateTimeImmutable('@1700000000'),
            true,
            ['school', '2025'],
        ), $entries[0]);
        self::assertEquals(new NetscapeEntry('https://example.org/programme/2026', 'Programme', '', ['Courses'], new DateTimeImmutable('@1700000100')), $entries[1]);
        self::assertEquals(new NetscapeEntry('https://example.org/deep?a=1&b=2', 'Deep link', "Line one\nline two", ['Courses', 'Sub & folder'], null, false), $entries[2]);
        self::assertEquals(new NetscapeEntry('https://example.org/back', 'Back in Courses', '', ['Courses']), $entries[3]);
        self::assertEquals(new NetscapeEntry('https://example.org/top', 'Top level', 'Last note, up to the end of its folder', [], new DateTimeImmutable('@1700000200')), $entries[4]);
    }

    public function testANoteRunsToTheEndOfTheFileWhenNothingClosesIt(): void
    {
        $entries = new NetscapeReader()->read("<DT><A HREF=\"https://example.org/\">A</A>\n<DD>Unclosed\r\nnote\twith a tab   \n  ");

        self::assertSame("Unclosed\nnote with a tab", $entries[0]->note);
    }

    public function testTheTagsAreReadWhateverTheirCase(): void
    {
        $entries = new NetscapeReader()->read('<dl><dt><h3>Folder</h3><dl><dt><a href="https://example.org/">Link</a><dd>One<br>two</dl></dl>');

        self::assertEquals([new NetscapeEntry('https://example.org/', 'Link', "One\ntwo", ['Folder'])], $entries);
    }

    public function testTheTextIsCleanedOfControlsAndScrubbed(): void
    {
        $entries = new NetscapeReader()->read("<A HREF=\" https://example.org/\x01x \">Ti\x07tle \xff</A><DD>No\x00te\x1B here");

        self::assertSame('https://example.org/ x', $entries[0]->url);
        self::assertSame('Ti tle ?', $entries[0]->title);
        self::assertSame('Note here', $entries[0]->note);
    }

    public function testALinkWithoutAddressIsLeftOutWithItsNote(): void
    {
        $entries = new NetscapeReader()->read('<DL><DT><A NAME="x">No address</A><DD>Orphan note<DT><A HREF="">Empty</A><DT><A HREF="https://example.org/">Kept</A></DL>');

        self::assertCount(1, $entries);
        self::assertSame('Kept', $entries[0]->title);
        self::assertSame('', $entries[0]->note);
    }

    public function testADescriptionAfterAFolderOrASeparatorIsNoNote(): void
    {
        $html = '<DT><A HREF="https://example.org/a">A</A><HR><DD>after a rule<DT><A HREF="https://example.org/b">B</A><DT><DD>after an empty term';

        self::assertSame(['', ''], array_map(static fn (NetscapeEntry $entry): string => $entry->note, new NetscapeReader()->read($html)));
        self::assertSame('', new NetscapeReader()->read('<DT><A HREF="https://example.org/a">A</A><DL><DD>inside</DL>')[0]->note);
        self::assertSame('', new NetscapeReader()->read('<DL><DT><A HREF="https://example.org/a">A</A></DL><DD>after')[0]->note);
    }

    public function testTheDatesOutOfReachAndTheUnknownPrivacyAreNull(): void
    {
        $entries = new NetscapeReader()->read(
            '<A HREF="https://example.org/1" ADD_DATE="253402300800">1</A>'
            .'<A HREF="https://example.org/2" ADD_DATE="-5">2</A>'
            .'<A HREF="https://example.org/3" ADD_DATE="1700000000123">3</A>'
            .'<A HREF="https://example.org/4" ADD_DATE="253402300799" PRIVATE=" 0 ">4</A>'
            .'<A HREF="https://example.org/5" ADD_DATE="0" PRIVATE="yes">5</A>',
        );

        self::assertNull($entries[0]->addedAt);
        self::assertNull($entries[1]->addedAt);
        self::assertNull($entries[2]->addedAt);
        self::assertEquals(new DateTimeImmutable('9999-12-31 23:59:59 UTC'), $entries[3]->addedAt);
        self::assertFalse($entries[3]->private);
        self::assertEquals(new DateTimeImmutable('@0'), $entries[4]->addedAt);
        self::assertTrue($entries[4]->private);
        self::assertNull($entries[0]->private);
    }

    public function testAFolderWithoutNameAddsNoLevel(): void
    {
        $entries = new NetscapeReader()->read('<DL><DT><H3> </H3><DL><DT><A HREF="https://example.org/">A</A></DL><DL><DT><A HREF="https://example.org/b">B</A></DL></DL>');

        self::assertSame([[], []], [$entries[0]->folders, $entries[1]->folders]);
    }

    public function testAnUnclosedTitleIsNoLink(): void
    {
        self::assertSame([], new NetscapeReader()->read('<DT><A HREF="https://example.org/">never closed'));
        self::assertSame([], new NetscapeReader()->read('</A><DT><H3>Folder</A>'));
    }

    public function testTheFileIsBounded(): void
    {
        $reader = new NetscapeReader();

        self::assertThrown(InvalidBookmark::class, 'A bookmark file holds 16777216 bytes at most.', static fn (): array => $reader->read(str_repeat(' ', NetscapeReader::MAX_BYTES + 1)));
        self::assertSame([], $reader->read(str_repeat(' ', NetscapeReader::MAX_BYTES)));
        self::assertCount(NetscapeReader::MAX_ENTRIES, $reader->read(str_repeat('<A HREF=x>t</A>', NetscapeReader::MAX_ENTRIES)));
        self::assertThrown(InvalidBookmark::class, 'A bookmark file holds 100000 links at most.', static fn (): array => $reader->read(str_repeat('<A HREF=x>t</A>', NetscapeReader::MAX_ENTRIES + 1)));
    }
}
