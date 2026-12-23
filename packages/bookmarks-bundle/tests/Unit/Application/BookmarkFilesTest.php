<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\BookmarksBundle\Application\BookmarkFiles;
use Phil\BookmarksBundle\Application\BookmarkLists;
use Phil\BookmarksBundle\Application\Bookmarks;
use Phil\BookmarksBundle\Application\Netscape\ExportOmissions;
use Phil\BookmarksBundle\Application\Netscape\ImportPreview;
use Phil\BookmarksBundle\Application\Netscape\ImportRow;
use Phil\BookmarksBundle\Application\Netscape\ImportStatus;
use Phil\BookmarksBundle\Application\Netscape\NetscapeEntry;
use Phil\BookmarksBundle\Domain\Exception\InvalidBookmark;
use Phil\BookmarksBundle\Domain\Exception\LimitReached;
use Phil\BookmarksBundle\Domain\Identifier;
use Phil\BookmarksBundle\Domain\Model\Bookmark;
use Phil\BookmarksBundle\Domain\ValueObject\Target;
use Phil\BookmarksBundle\Infrastructure\Links\LinkTargets;
use Phil\BookmarksBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\BookmarksBundle\Tests\Unit\Fixture\RecordingRepository;
use Phil\BookmarksBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use RuntimeException;

#[CoversClass(BookmarkFiles::class)]
#[CoversClass(ExportOmissions::class)]
#[CoversClass(ImportPreview::class)]
#[CoversClass(ImportRow::class)]
final class BookmarkFilesTest extends TestCase
{
    use AssertsThrown;

    private const string FILE = <<<'HTML'
        <!DOCTYPE NETSCAPE-Bookmark-file-1>
        <DL><p>
            <DT><H3>Courses</H3>
            <DL><p>
                <DT><A HREF="https://example.org/programme/2025" ADD_DATE="1700000000" PRIVATE="0">Programme</A>
                <DD>For the 2025 cohort.

        Read the second part first.
                <DT><A HREF="https://example.org/programme/2026" ADD_DATE="1700000100">Programme</A>
                <DD>For the 2026 cohort.
            </DL><p>
            <DT><A HREF="https://example.org/top">Top</A>
        </DL><p>
        HTML;

    private World $world;

    private BookmarkFiles $files;

    protected function setUp(): void
    {
        $this->world = new World();
        $this->files = new BookmarkFiles($this->world->bookmarks, $this->world->lists, $this->world->repository, new LinkTargets());
    }

    public function testThePreviewShowsWhatTheImportWouldDoWithoutWritingAnything(): void
    {
        $preview = $this->files->preview('ana', self::FILE);

        self::assertCount(3, $preview->rows);
        self::assertSame(['Courses'], $preview->newLists);
        self::assertSame(3, $preview->count(ImportStatus::New));
        self::assertSame(0, $preview->count(ImportStatus::Kept));

        $first = $preview->rows[0];
        self::assertSame(ImportStatus::New, $first->status);
        self::assertEquals(new Target(LinkTargets::TYPE, 'https://example.org/programme/2025'), $first->target);
        self::assertSame('Programme', $first->label);
        self::assertSame("For the 2025 cohort.\n\nRead the second part first.", $first->note);
        self::assertSame('Courses', $first->list);
        self::assertFalse($first->noteCut);
        self::assertTrue($first->fileSaysPublic());
        self::assertFalse($preview->rows[1]->fileSaysPublic());
        self::assertNull($preview->rows[2]->list);

        self::assertSame(0, $this->world->bookmarks->count('ana'));
        self::assertSame([], $this->world->lists->lists('ana'));
        self::assertSame([], $this->world->repository->takeSaved());
    }

    public function testTwoLinksOfTheSameTitleSurviveTheImportAndTheExportInTheirOrder(): void
    {
        $this->files->import('ana', self::FILE);
        $html = $this->files->export('ana');

        $first = strpos($html, '<A HREF="https://example.org/programme/2025" ADD_DATE="1700000000" PRIVATE="1">Programme</A>');
        $second = strpos($html, '<A HREF="https://example.org/programme/2026" ADD_DATE="1700000100" PRIVATE="1">Programme</A>');
        self::assertIsInt($first);
        self::assertIsInt($second);
        self::assertLessThan($second, $first);
        self::assertStringContainsString("<DD>For the 2025 cohort.\n\nRead the second part first.\n", $html);
        self::assertStringContainsString('<DT><H3>Courses</H3>', $html);
        self::assertLessThan(strpos($html, 'https://example.org/top'), $second);

        $again = new World();
        $files = new BookmarkFiles($again->bookmarks, $again->lists, $again->repository, new LinkTargets());
        $files->import('ana', $html);
        self::assertSame($html, $files->export('ana'));
    }

    public function testTheImportKeepsTheNotesTheDatesAndTheFolders(): void
    {
        $preview = $this->files->import('ana', self::FILE);
        $bookmarks = $this->world->bookmarks->bookmarks('ana');
        [$list] = $this->world->lists->lists('ana');

        self::assertSame(3, $preview->count(ImportStatus::New));
        self::assertSame('Courses', $list->name());
        self::assertCount(3, $bookmarks);
        self::assertSame(['https://example.org/top', 'https://example.org/programme/2026', 'https://example.org/programme/2025'], array_map(static fn (Bookmark $bookmark): string => $bookmark->target()->id, $bookmarks));
        self::assertEquals(new DateTimeImmutable('@1700000000'), $bookmarks[2]->createdAt());
        self::assertSame("For the 2025 cohort.\n\nRead the second part first.", $bookmarks[2]->note());
        self::assertSame($list->id(), $bookmarks[2]->listId());
        self::assertSame($list->id(), $bookmarks[1]->listId());
        self::assertNull($bookmarks[0]->listId());
        self::assertEquals($this->world->clock->now(), $bookmarks[0]->createdAt());
        self::assertSame('', $bookmarks[0]->note());
        self::assertFalse($this->world->lists->get('ana', $list->id())->isShared());
    }

    public function testWhatIsKeptRepeatedUnlinkedOrRefusedIsLeftOut(): void
    {
        $world = new World(['link']);
        $files = new BookmarkFiles($world->bookmarks, $world->lists, $world->repository, new LinkTargets());
        $world->bookmarks->add('ana', new Target('link', 'https://example.org/kept'), 'Kept', new DateTimeImmutable('2020-01-01 UTC'));
        $world->bookmarks->annotate('ana', $world->bookmarks->bookmarks('ana')[0]->id(), 'Mine');
        $world->policy->private['link:https://example.org/secret'] = ['bob'];

        $html = '<DL><DT><H3>Folder</H3><DL>'
            .'<DT><A HREF="https://example.org/kept">Kept again</A><DD>Theirs'
            .'<DT><A HREF="https://example.org/new">New</A>'
            .'<DT><A HREF="https://example.org/new">New twice</A>'
            .'<DT><A HREF="mailto:ana@example.org">Mail</A>'
            .'<DT><A HREF="https://example.org/secret">Secret</A>'
            .'</DL></DL>';

        $preview = $files->import('ana', $html);

        self::assertSame([ImportStatus::Kept, ImportStatus::New, ImportStatus::Repeated, ImportStatus::Unlinked, ImportStatus::Refused], array_map(static fn (ImportRow $row): ImportStatus => $row->status, $preview->rows));
        self::assertNull($preview->rows[3]->target);
        self::assertSame('Mail', $preview->rows[3]->label);
        self::assertSame(['Folder'], $preview->newLists);
        self::assertSame(2, $world->bookmarks->count('ana'));

        $kept = $world->bookmarks->find('ana', new Target('link', 'https://example.org/kept'));
        self::assertInstanceOf(Bookmark::class, $kept);
        self::assertSame('Mine', $kept->note());
        self::assertSame('Kept', $kept->label());
        self::assertNull($kept->listId());

        $again = $files->import('ana', $html);
        self::assertSame(0, $again->count(ImportStatus::New));
        self::assertSame([], $again->newLists);
        self::assertCount(1, $world->lists->lists('ana'));
    }

    public function testAnExistingListTakesTheBookmarksOfItsFolderWhateverTheCase(): void
    {
        $list = $this->world->lists->create('ana', 'courses');
        $preview = $this->files->import('ana', self::FILE);

        self::assertSame([], $preview->newLists);
        self::assertSame('courses', $preview->rows[0]->list);
        self::assertSame($list->id(), $this->world->bookmarks->find('ana', new Target('link', 'https://example.org/programme/2025'))?->listId());
        self::assertCount(1, $this->world->lists->lists('ana'));
    }

    public function testTwoFoldersOfTheSameNameMakeOneNewList(): void
    {
        $preview = $this->files->preview('ana', '<DT><H3>Read</H3><DL><DT><A HREF="https://example.org/a">A</A></DL><DT><H3>READ</H3><DL><DT><A HREF="https://example.org/b">B</A></DL>');

        self::assertSame(['Read'], $preview->newLists);
        self::assertSame(['Read', 'Read'], [$preview->rows[0]->list, $preview->rows[1]->list]);
    }

    public function testTheNestedFoldersMakeOneListNamedByTheirPathCutToItsLength(): void
    {
        $long = str_repeat('b', 120);
        $preview = $this->files->preview('ana', '<DL><DT><H3>Courses</H3><DL><DT><H3>2025</H3><DL><DT><A HREF="https://example.org/a">A</A></DL><DT><H3>'.$long.'</H3><DL><DT><A HREF="https://example.org/b">B</A></DL></DL></DL>');

        self::assertSame('Courses / 2025', $preview->rows[0]->list);
        self::assertSame(mb_substr('Courses / '.$long, 0, Identifier::MAX_LIST_NAME_LENGTH), $preview->rows[1]->list);

        $preview = $this->files->preview('ana', '<DT><H3>'.str_repeat('é', 120).'</H3><DL><DT><A HREF="https://example.org/a">A</A></DL>');
        self::assertSame(str_repeat('é', Identifier::MAX_LIST_NAME_LENGTH), $preview->rows[0]->list);
    }

    public function testALongNoteIsCutAndSaysSoAndALinkWithoutTitleTakesItsAddress(): void
    {
        $note = str_repeat('a', Identifier::MAX_NOTE_LENGTH);
        $preview = $this->files->preview('ana', '<DT><A HREF="https://example.org/a"></A><DD>'.$note.'b<DT><A HREF="https://example.org/b">B</A><DD>'.$note);

        self::assertSame($note, $preview->rows[0]->note);
        self::assertTrue($preview->rows[0]->noteCut);
        self::assertSame('https://example.org/a', $preview->rows[0]->label);
        self::assertSame($note, $preview->rows[1]->note);
        self::assertFalse($preview->rows[1]->noteCut);

        $note = str_repeat('é', Identifier::MAX_NOTE_LENGTH);
        $preview = $this->files->preview('ana', '<DT><A HREF="https://example.org/a">A</A><DD>'.$note.'è<DT><A HREF="https://example.org/b">B</A><DD>'.$note);

        self::assertSame($note, $preview->rows[0]->note);
        self::assertTrue($preview->rows[0]->noteCut);
        self::assertFalse($preview->rows[1]->noteCut);
    }

    public function testNothingIsWrittenWhenTheBookmarksWouldPassTheLimit(): void
    {
        $world = new World([], 2);
        $files = new BookmarkFiles($world->bookmarks, $world->lists, $world->repository, new LinkTargets());

        self::assertThrown(LimitReached::class, 'A member keeps at most 2 bookmarks.', static fn (): ImportPreview => $files->import('ana', self::FILE));
        self::assertSame(0, $world->bookmarks->count('ana'));
        self::assertSame([], $world->lists->lists('ana'));

        $world = new World([], 3);
        $files = new BookmarkFiles($world->bookmarks, $world->lists, $world->repository, new LinkTargets());
        $world->bookmarks->add('ana', new Target('link', 'https://example.org/top'), 'Top');
        self::assertSame(2, $files->import('ana', self::FILE)->count(ImportStatus::New));
        self::assertSame(3, $world->bookmarks->count('ana'));
    }

    public function testNothingIsWrittenWhenTheListsWouldPassTheLimit(): void
    {
        $world = new World(maxLists: 1);
        $files = new BookmarkFiles($world->bookmarks, $world->lists, $world->repository, new LinkTargets());
        $world->lists->create('ana', 'Other');

        self::assertThrown(LimitReached::class, 'A member keeps at most 1 lists.', static fn (): ImportPreview => $files->import('ana', self::FILE));
        self::assertSame(0, $world->bookmarks->count('ana'));

        $world->lists->create('bob', 'Courses');
        self::assertSame(3, $files->import('bob', self::FILE)->count(ImportStatus::New));

        $world = new World(maxLists: 2);
        $files = new BookmarkFiles($world->bookmarks, $world->lists, $world->repository, new LinkTargets());
        $world->lists->create('ana', 'Other');
        $twoFolders = '<DT><H3>One</H3><DL><DT><A HREF="https://example.org/a">A</A></DL><DT><H3>Two</H3><DL><DT><A HREF="https://example.org/b">B</A></DL>';

        self::assertThrown(LimitReached::class, 'A member keeps at most 2 lists.', static fn (): ImportPreview => $files->import('ana', $twoFolders));
        self::assertCount(1, $world->lists->lists('ana'));
    }

    /**
     * A subscriber of BookmarkAdded that fails stops the import; the import run again finishes it.
     */
    public function testAnImportStoppedByASubscriberLosesNoNoteNorListOnceRunAgain(): void
    {
        $repository = new RecordingRepository();
        $events = new class implements EventDispatcherInterface {
            public int $left = 1;

            #[Override]
            public function dispatch(object $event): object
            {
                if (0 === $this->left--) {
                    throw new RuntimeException('The subscriber failed.');
                }

                return $event;
            }
        };
        $files = new BookmarkFiles(new Bookmarks($repository, $this->world->policy, $this->world->clock, $events), new BookmarkLists($repository, $this->world->policy, $this->world->clock), $repository, new LinkTargets());

        self::assertThrown(RuntimeException::class, 'The subscriber failed.', static fn (): ImportPreview => $files->import('ana', self::FILE));
        $again = $files->import('ana', self::FILE);

        self::assertSame(2, $again->count(ImportStatus::Kept));
        self::assertSame(1, $again->count(ImportStatus::New));
        [$list] = $repository->lists('ana');
        [$first, $second] = [$repository->findByTarget('ana', new Target('link', 'https://example.org/programme/2025')), $repository->findByTarget('ana', new Target('link', 'https://example.org/programme/2026'))];
        self::assertSame("For the 2025 cohort.\n\nRead the second part first.", $first?->note());
        self::assertSame('For the 2026 cohort.', $second?->note());
        self::assertSame([$list->id(), $list->id()], [$first->listId(), $second->listId()]);
        self::assertSame(3, $repository->count('ana'));
    }

    public function testTheExportSaysWhatItsFileLeavesOut(): void
    {
        $lesson = $this->world->bookmarks->add('ana', World::lesson(), 'Lesson');
        $this->world->bookmarks->remind('ana', $lesson->id(), $this->world->clock->now()->modify('+1 day'));
        $dated = $this->world->bookmarks->add('ana', new Target('link', 'https://example.org/dated'), 'Dated');
        $this->world->bookmarks->remind('ana', $dated->id(), $this->world->clock->now()->modify('+1 day'));
        $this->world->bookmarks->add('ana', new Target('link', 'https://example.org/'), 'Example');
        $this->world->bookmarks->add('bob', World::lesson('2'), 'Bob');

        $omissions = $this->files->omissions('ana');

        self::assertSame([$lesson], $omissions->withoutAddress);
        self::assertSame([$dated], $omissions->withoutReminder);
        self::assertFalse($omissions->isEmpty());
        self::assertTrue($this->files->omissions('carl')->isEmpty());
        self::assertFalse($this->files->omissions('bob')->isEmpty());
        self::assertFalse(new ExportOmissions([], [$dated])->isEmpty());
        self::assertThrown(InvalidBookmark::class, 'A member', fn (): ExportOmissions => $this->files->omissions(' '));
    }

    public function testTheExportLeavesOutTheTargetsWithoutAddressAndKeepsTheEmptyListsOut(): void
    {
        $this->world->lists->create('ana', 'Empty');
        $list = $this->world->lists->create('ana', 'Lessons');
        $lesson = $this->world->bookmarks->add('ana', World::lesson(), 'Lesson');
        $this->world->bookmarks->file('ana', $lesson->id(), $list->id());
        $this->world->bookmarks->add('ana', new Target('link', 'https://example.org/'), 'Example');
        $this->world->bookmarks->add('ana', new Target('link', 'https://example.org/second'), 'Second');
        $this->world->bookmarks->add('bob', new Target('link', 'https://example.org/bob'), 'Bob');

        $html = $this->files->export('ana', 'Ana');

        self::assertStringNotContainsString('Lesson', $html);
        self::assertStringNotContainsString('Empty', $html);
        self::assertStringNotContainsString('bob', $html);
        self::assertStringContainsString('<TITLE>Ana</TITLE>', $html);
        self::assertStringContainsString('    <DT><A HREF="https://example.org/" ADD_DATE="'.$this->world->clock->now()->getTimestamp().'" PRIVATE="1">Example</A>', $html);
        self::assertStringContainsString('>Second</A>', $html);
        self::assertStringContainsString('<H1>Bookmarks</H1>', $this->files->export('ana'));
    }

    public function testTheMemberAndTheFileAreChecked(): void
    {
        self::assertThrown(InvalidBookmark::class, 'A member', fn (): ImportPreview => $this->files->preview('ana@example.org', self::FILE));
        self::assertThrown(InvalidBookmark::class, 'A member', fn (): ImportPreview => $this->files->import('', self::FILE));
        self::assertThrown(InvalidBookmark::class, 'A member', fn (): string => $this->files->export(' '));
        self::assertThrown(InvalidBookmark::class, 'bytes at most', fn (): ImportPreview => $this->files->import('ana', str_repeat(' ', 16_777_217)));
    }

    public function testTheTargetsAreLookedForInChunksOfTheMostAmongAllows(): void
    {
        $html = '';

        for ($i = 0; $i < Identifier::MAX_AMONG + 5; ++$i) {
            $html .= '<DT><A HREF="https://example.org/'.$i.'">'.$i.'</A>';
        }

        $this->world->bookmarks->add('ana', new Target('link', 'https://example.org/1'), 'Kept');
        $this->world->bookmarks->add('ana', new Target('link', 'https://example.org/'.(Identifier::MAX_AMONG + 2)), 'Kept');

        $preview = $this->files->preview('ana', $html);

        self::assertSame(2, $preview->count(ImportStatus::Kept));
        self::assertSame(ImportStatus::Kept, $preview->rows[1]->status);
        self::assertSame(ImportStatus::Kept, $preview->rows[Identifier::MAX_AMONG + 2]->status);
    }

    public function testAnEntryWithoutPrivacyIsPrivateAndNotPublic(): void
    {
        $row = new ImportRow(new NetscapeEntry('https://example.org/', 'T'), ImportStatus::New, null, 'T', '', null);

        self::assertFalse($row->fileSaysPublic());
        self::assertFalse($row->noteCut);
        self::assertSame(Bookmarks::DEFAULT_MAX_BOOKMARKS, $this->world->bookmarks->limit());
        self::assertSame(BookmarkLists::DEFAULT_MAX_LISTS, $this->world->lists->limit());
    }
}
