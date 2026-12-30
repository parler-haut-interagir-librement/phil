<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Application;

use Closure;
use Phil\Ujo\Block;
use Phil\Ujo\Document;
use Phil\WikiBundle\Application\Content;
use Phil\WikiBundle\Application\Levels;
use Phil\WikiBundle\Application\Pages;
use Phil\WikiBundle\Application\WikiAccess;
use Phil\WikiBundle\Domain\Exception\MoveRefused;
use Phil\WikiBundle\Domain\Exception\PageConflict;
use Phil\WikiBundle\Domain\Exception\RevisionNotFound;
use Phil\WikiBundle\Domain\Model\Link;
use Phil\WikiBundle\Domain\Model\Page;
use Phil\WikiBundle\Domain\Model\Revision;
use Phil\WikiBundle\Infrastructure\Memory\InMemoryWikiRepository;
use Phil\WikiBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\WikiBundle\Tests\Unit\Fixture\RecordingRepository;
use Phil\WikiBundle\Tests\Unit\Fixture\RulesPolicy;
use Phil\WikiBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Uid\Ulid;

/**
 * What the service asks of the store — each page and revision it changes is saved, the reads are bounded — and what it
 * does without a dispatcher.
 */
#[CoversClass(Pages::class)]
final class PagesStoreTest extends TestCase
{
    use AssertsThrown;

    private RecordingRepository $store;

    private World $world;

    protected function setUp(): void
    {
        $this->store = new RecordingRepository(new InMemoryWikiRepository());
        $this->world = new World(repository: $this->store);
    }

    private function create(string $title, ?string $parentId = null, string $text = 'x'): Page
    {
        return $this->world->pages->create(World::WIKI, 'alice', $title, World::doc($text), $parentId);
    }

    /**
     * A chain of pages, each the child of the one before, written straight to the store.
     *
     * @return list<Page>
     */
    private function chain(int $length): array
    {
        $pages = [];

        for ($i = 0; $i < $length; ++$i) {
            $page = new Page(new Ulid()->toBase32(), World::WIKI, 'Level '.$i, $this->world->clock->now());
            $page->place([] === $pages ? null : $pages[$i - 1]->id(), $i, 0);
            $this->store->save($page);
            $pages[] = $page;
        }

        return $pages;
    }

    public function testEveryChangeWorksWithoutADispatcher(): void
    {
        $access = new WikiAccess($this->store, new RulesPolicy());
        $pages = new Pages($access, new Content(), new Levels(['book', 'chapter', 'page'], 4), new MockClock('2026-12-02 10:00:00 UTC'));

        $book = $pages->create(World::WIKI, 'alice', 'Book', World::doc('x'));
        $chapter = $pages->create(World::WIKI, 'alice', 'Chapter', World::doc('x'), $book->id());
        $pages->autosave($chapter->id(), 'alice', static fn (Document $document): Document => World::doc('amended'));
        $pages->autosave($chapter->id(), 'bob', static fn (Document $document): Document => World::doc('added'));
        $pages->edit($chapter->id(), 'alice', World::doc('edited'), 2, $this->store->revision($chapter->id(), 2)?->fingerprint() ?? '');
        $pages->restore($chapter->id(), 'alice', 1);
        $pages->rename($chapter->id(), 'mod', 'Renamed');
        $pages->move($chapter->id(), 'mod', null);
        $pages->protect($chapter->id(), 'mod');
        $pages->delete($chapter->id(), 'mod');

        self::assertNull($this->store->find($chapter->id()));
        self::assertNotNull($this->store->find($book->id()));
    }

    public function testAnAutosaveWithoutChangeIsLeftAlone(): void
    {
        $page = $this->create('Page', text: 'One');
        $saved = $this->store->revision($page->id(), 1)?->savedAt();
        $this->world->events->take();
        $this->world->clock->modify('+10 seconds');

        $this->store->reset();

        $revision = $this->world->pages->autosave($page->id(), 'alice', static fn (Document $document): Document => $document);

        self::assertSame(1, $revision->number());
        self::assertEquals($saved, $revision->savedAt());
        self::assertSame([], $this->world->events->take());
        self::assertSame([], $this->store->calls('saveRevision'));
        self::assertSame([], $this->store->savedPages());
    }

    public function testAnAmendingAutosaveSavesTheRevisionAndThePage(): void
    {
        $page = $this->create('Page', text: 'One');
        $this->world->clock->modify('+10 seconds');
        $this->store->reset();

        $revision = $this->world->pages->autosave($page->id(), 'alice', static fn (Document $document): Document => World::doc('Two'));

        self::assertSame(1, $revision->number());
        self::assertSame([[$revision]], $this->store->calls('saveRevision'));
        self::assertSame([$page->id()], $this->store->savedPages());
    }

    public function testACommitSavesTheRevisionAndThePage(): void
    {
        $page = $this->create('Page', text: 'One');
        $this->store->reset();

        $revision = $this->world->edit($page->id(), 'bob', World::doc('Two'), 1);

        self::assertSame([[$revision]], $this->store->calls('saveRevision'));
        self::assertSame([$page->id()], $this->store->savedPages());
    }

    /**
     * The save that came first, between the read of the page and the transaction of the next one: an amendment, or a
     * revision more.
     *
     * @return iterable<string, array{string}>
     */
    public static function firstSavers(): iterable
    {
        yield 'an amendment' => ['alice'];
        yield 'a new revision' => ['bob'];
    }

    #[DataProvider('firstSavers')]
    public function testASaveOvertakenIsRefused(string $first): void
    {
        $page = $this->create('Page', text: 'One');
        $this->world->edit($page->id(), 'alice', World::doc('Two'), 1);
        $pages = $this->world->pages;
        $overtake = static fn (string $text): Closure => static fn (): Revision => $pages->autosave($page->id(), $first, static fn (): Document => World::doc($text));
        $message = 'The page was saved by another edit in the meantime.';

        $this->store->overtaking = $overtake('First');
        self::assertThrown(PageConflict::class, $message, fn (): Revision => $this->world->edit($page->id(), 'cy', World::doc('Second'), 2));
        self::assertStringContainsString('First', $this->latest($page)->content());

        $this->store->overtaking = $overtake('Third');
        self::assertThrown(PageConflict::class, $message, static fn (): Revision => $pages->restore($page->id(), 'cy', 1));
        self::assertStringContainsString('Third', $this->latest($page)->content());
    }

    #[DataProvider('firstSavers')]
    public function testAnAutosaveOvertakenIsAppliedToTheNewerContent(string $first): void
    {
        $page = $this->create('Page', text: 'One');
        $append = static fn (string $id): Closure => static fn (Document $content): Document => $content->withBlocks([...$content->blocks, new Block($id, 'paragraph', ['text' => $id])]);
        $this->store->overtaking = fn (): Revision => $this->world->pages->autosave($page->id(), $first, $append('first'));

        $revision = $this->world->pages->autosave($page->id(), 'alice', $append('second'));

        self::assertSame(['One', 'first', 'second'], $this->world->content->texts($this->world->content->decode($revision->content())));
        self::assertSame($revision, $this->latest($page));
    }

    public function testAnAutosaveAlwaysOvertakenGivesUp(): void
    {
        $page = $this->create('Page', text: 'One');
        $tries = 0;

        self::assertThrown(PageConflict::class, 'The page was saved by another edit in the meantime.', function () use ($page, &$tries): void {
            $this->world->pages->autosave($page->id(), 'alice', function () use ($page, &$tries): Document {
                ++$tries;
                $this->store->overtaking = function () use ($page, $tries): void {
                    $this->world->edit($page->id(), 'bob', World::doc('Bob '.$tries), $page->latestRevision());
                };

                return World::doc('Alice');
            });
        });
        self::assertSame(3, $tries);
        self::assertStringContainsString('Bob 3', $this->latest($page)->content());
    }

    private function latest(Page $page): Revision
    {
        return $this->store->revision($page->id(), $page->latestRevision()) ?? self::fail('The page has no latest revision.');
    }

    public function testARenameSavesThePage(): void
    {
        $page = $this->create('Page');
        $this->store->reset();

        $this->world->pages->rename($page->id(), 'mod', 'Renamed');

        self::assertSame([$page->id()], $this->store->savedPages());
    }

    public function testProtectingSavesThePage(): void
    {
        $page = $this->create('Page');
        $this->store->reset();

        $this->world->pages->protect($page->id(), 'mod');

        self::assertSame([$page->id()], $this->store->savedPages());
    }

    public function testMovingSavesTheSiblingsAndTheSubtree(): void
    {
        $root = $this->create('Root');
        $a = $this->create('A', $root->id());
        $b = $this->create('B', $root->id());
        $a1 = $this->create('A1', $a->id());

        $this->store->reset();
        $this->world->pages->move($b->id(), 'mod', $root->id(), before: $a->id());
        self::assertEqualsCanonicalizing([$b->id(), $a->id()], $this->store->savedPages());

        $this->store->reset();
        $this->world->pages->move($a->id(), 'mod', $b->id());
        self::assertEqualsCanonicalizing([$a->id(), $a1->id()], $this->store->savedPages());
        self::assertSame(3, $a1->depth());
    }

    public function testDeletingSavesWhatItChanges(): void
    {
        $top = $this->create('Top');
        $before = $this->create('Before', $top->id());
        $page = $this->create('Page', $top->id());
        $after = $this->create('After', $top->id());
        $c1 = $this->create('C1', $page->id());
        $c2 = $this->create('C2', $page->id());
        $g1 = $this->create('G1', $c1->id());

        $this->store->reset();
        $this->world->pages->delete($page->id(), 'mod');

        self::assertEqualsCanonicalizing(
            [$c1->id(), $c2->id(), $g1->id(), $before->id(), $c1->id(), $c2->id(), $after->id()],
            $this->store->savedPages(),
        );
        self::assertSame([[$page]], $this->store->calls('remove'));
        self::assertSame(2, $g1->depth());
        self::assertSame([$top->id(), 1, 1], [$c1->parentId(), $c1->depth(), $c1->position()]);
        self::assertSame(2, $c2->position());
        self::assertSame(3, $after->position());
    }

    public function testTheLinksAreStoredAsAList(): void
    {
        $this->store->reset();

        $page = $this->create('Page', text: '[[B]] and [[A]] and [[B]] and [[Page]]');

        $calls = $this->store->calls('replaceLinks');
        self::assertCount(1, $calls);
        self::assertSame($page->id(), $calls[0][0]);
        $links = $calls[0][1];
        self::assertIsArray($links);
        self::assertIsList($links);
        self::assertSame(['b', 'a'], array_map(static fn (mixed $link): string => $link instanceof Link ? $link->targetSlug() : '', $links));
    }

    public function testAPageWithoutItsLatestRevisionIsReportedMissing(): void
    {
        $page = new Page(new Ulid()->toBase32(), World::WIKI, 'Bare', $this->world->clock->now());
        $this->store->save($page);

        self::assertThrown(RevisionNotFound::class, '', fn (): Revision => $this->world->edit($page->id(), 'alice', World::doc('x'), 0));
        self::assertThrown(RevisionNotFound::class, '', fn (): Revision => $this->world->pages->autosave($page->id(), 'alice', static fn (Document $document): Document => $document));
    }

    public function testAMoveIntoAFullParentIsRefused(): void
    {
        $parent = $this->create('Parent');
        $mover = $this->create('Mover');

        for ($i = 0; $i < Pages::MAX_CHILDREN - 1; ++$i) {
            $child = new Page(\sprintf('01JKC%021d', $i), World::WIKI, 'Child '.$i, $this->world->clock->now());
            $child->place($parent->id(), 1, $i);
            $this->store->save($child);
        }

        self::assertSame($mover, $this->world->pages->move($mover->id(), 'mod', $parent->id()));

        $other = $this->create('Other');
        self::assertThrown(MoveRefused::class, 'A page holds at most 1000 children.', fn (): Page => $this->world->pages->move($other->id(), 'mod', $parent->id()));
    }

    public function testAPageIsNeverMovedUnderItsDeepestDescendant(): void
    {
        $world = new World(new Levels([], Levels::MAX_DEPTH), repository: $this->store);
        $chain = $this->chain(Levels::MAX_DEPTH + 1);

        self::assertThrown(MoveRefused::class, 'A page goes under neither itself nor one of its descendants.', static fn (): Page => $world->pages->move($chain[0]->id(), 'mod', $chain[Levels::MAX_DEPTH]->id()));
    }

    public function testTheSearchForAnAncestorIsBounded(): void
    {
        $world = new World(new Levels([], Levels::MAX_DEPTH), repository: $this->store);
        $chain = $this->chain(Levels::MAX_DEPTH + 2);

        self::assertThrown(MoveRefused::class, 'No page sits deeper than 32 in this wiki.', static fn (): Page => $world->pages->move($chain[0]->id(), 'mod', $chain[Levels::MAX_DEPTH + 1]->id()));
    }

    public function testTheSubtreeIsBoundedByTheDepth(): void
    {
        $chain = $this->chain(Levels::MAX_DEPTH + 3);

        $this->world->pages->delete($chain[0]->id(), 'mod');

        self::assertSame(Levels::MAX_DEPTH, $chain[Levels::MAX_DEPTH + 1]->depth());
        self::assertSame(Levels::MAX_DEPTH + 2, $chain[Levels::MAX_DEPTH + 2]->depth());
    }

    public function testTheSubtreeIsReadOneDepthAtATimeAndStopsAtTheBottom(): void
    {
        $page = $this->create('Page');
        $child = $this->create('Child', $page->id());
        $this->store->reset();

        $this->world->pages->delete($page->id(), 'mod');

        self::assertSame(
            [[World::WIKI, [$page->id()], Pages::MAX_SUBTREE + 1], [World::WIKI, [$child->id()], Pages::MAX_SUBTREE]],
            $this->store->calls('childrenOf'),
        );
    }

    public function testAnErasedRevisionIsSaved(): void
    {
        $page = $this->create('Page');
        $this->world->edit($page->id(), 'bob', World::doc('Two'), 1);
        $this->store->reset();

        $erased = $this->world->pages->eraseRevision($page->id(), 'mod', 1);

        self::assertSame([[$erased]], $this->store->calls('saveRevision'));
    }
}
