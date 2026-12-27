<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Application;

use Phil\Ujo\Block;
use Phil\Ujo\Document;
use Phil\WikiBundle\Application\Content;
use Phil\WikiBundle\Application\Levels;
use Phil\WikiBundle\Application\Pages;
use Phil\WikiBundle\Application\WikiAccess;
use Phil\WikiBundle\Domain\Enum\WikiAction;
use Phil\WikiBundle\Domain\Event\PageCreated;
use Phil\WikiBundle\Domain\Event\PageDeleted;
use Phil\WikiBundle\Domain\Event\PageMoved;
use Phil\WikiBundle\Domain\Event\PageProtected;
use Phil\WikiBundle\Domain\Event\PageRevised;
use Phil\WikiBundle\Domain\Exception\ActionNotAllowed;
use Phil\WikiBundle\Domain\Exception\InvalidWiki;
use Phil\WikiBundle\Domain\Exception\MoveRefused;
use Phil\WikiBundle\Domain\Exception\PageConflict;
use Phil\WikiBundle\Domain\Exception\PageNotFound;
use Phil\WikiBundle\Domain\Exception\RevisionNotFound;
use Phil\WikiBundle\Domain\Model\Category;
use Phil\WikiBundle\Domain\Model\Link;
use Phil\WikiBundle\Domain\Model\Page;
use Phil\WikiBundle\Domain\Model\Revision;
use Phil\WikiBundle\Infrastructure\Memory\InMemoryWikiRepository;
use Phil\WikiBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\WikiBundle\Tests\Unit\Fixture\RulesPolicy;
use Phil\WikiBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Pages::class)]
#[CoversClass(WikiAccess::class)]
#[CoversClass(PageCreated::class)]
#[CoversClass(PageRevised::class)]
#[CoversClass(PageMoved::class)]
#[CoversClass(PageDeleted::class)]
#[CoversClass(PageProtected::class)]
final class PagesTest extends TestCase
{
    use AssertsThrown;

    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
    }

    public function testCreatingAPage(): void
    {
        $page = $this->world->pages->create(World::WIKI, 'alice', 'Économie', World::doc('See [[Algebra]] and [[Économie]] and [[algebra|it]].'), summary: 'First', categories: ['Course', 'course', 'Basics']);

        self::assertSame('economie', $page->slug());
        self::assertSame(1, $page->latestRevision());
        self::assertSame(0, $page->depth());
        self::assertSame(0, $page->position());
        $revision = $this->world->repository->revision($page->id(), 1);
        self::assertNotNull($revision);
        self::assertSame('alice', $revision->author());
        self::assertSame('First', $revision->summary());
        self::assertSame('Économie', $revision->title());
        self::assertStringNotContainsString('"time"', $revision->content());
        self::assertSame(['algebra'], array_map(static fn (Link $link): string => $link->targetSlug(), $this->world->repository->linksFrom($page->id())));
        self::assertSame('Algebra', $this->world->repository->linksFrom($page->id())[0]->targetTitle());
        self::assertSame(['Basics', 'Course'], array_map(static fn (Category $category): string => $category->name(), $this->world->repository->categoriesOf($page->id())));
        self::assertEquals([new PageCreated($page->id(), World::WIKI, 'alice'), new PageRevised($page->id(), 1, 'alice')], $this->world->events->take());
    }

    public function testTheTimeOfTheDocumentIsNotKept(): void
    {
        $page = $this->world->pages->create(World::WIKI, 'alice', 'Timed', new Document([new Block('a', 'paragraph', ['text' => 'x'])], 1_700_000_000_000, '2.31'));

        self::assertStringNotContainsString('1700000000000', $this->world->repository->revision($page->id(), 1)?->content() ?? '');
        self::assertStringContainsString('2.31', $this->world->repository->revision($page->id(), 1)?->content() ?? '');
    }

    public function testChildrenComeLastUnderTheirParent(): void
    {
        $book = $this->world->pages->create(World::WIKI, 'alice', 'Book', World::doc('x'));
        $first = $this->world->pages->create(World::WIKI, 'alice', 'First', World::doc('x'), $book->id());
        $second = $this->world->pages->create(World::WIKI, 'alice', 'Second', World::doc('x'), $book->id());

        self::assertSame([$book->id(), 1, 0], [$first->parentId(), $first->depth(), $first->position()]);
        self::assertSame([$book->id(), 1, 1], [$second->parentId(), $second->depth(), $second->position()]);
    }

    public function testCreatingIsRefused(): void
    {
        $page = $this->world->pages->create(World::WIKI, 'alice', 'Algebra', World::doc('x'));

        self::assertThrown(PageConflict::class, 'A page of the wiki holds the slug "algebra" already.', fn (): Page => $this->world->pages->create(World::WIKI, 'bob', 'ALGEBRA!', World::doc('x')));
        self::assertThrown(ActionNotAllowed::class, 'The policy refuses "create" on the wiki "course-1".', fn (): Page => $this->world->pages->create(World::WIKI, 'reader', 'Other', World::doc('x')));
        self::assertThrown(MoveRefused::class, 'A page and its parent are in the same wiki.', fn (): Page => $this->world->pages->create('course-2', 'alice', 'Other', World::doc('x'), $page->id()));
        self::assertThrown(PageNotFound::class, 'No page goes by', fn (): Page => $this->world->pages->create(World::WIKI, 'alice', 'Other', World::doc('x'), '01JKP00000000000000000000Z'));
        self::assertThrown(InvalidWiki::class, 'A member', fn (): Page => $this->world->pages->create(World::WIKI, 'a@b', 'Other', World::doc('x')));
        self::assertThrown(InvalidWiki::class, 'A wiki', fn (): Page => $this->world->pages->create('-', 'alice', 'Other', World::doc('x')));
        self::assertThrown(InvalidWiki::class, 'The content is not a valid UJO document', fn (): Page => $this->world->pages->create(World::WIKI, 'alice', 'Other', new Document([new Block('a', 'nope', [])])));
        self::assertThrown(InvalidWiki::class, 'A category', fn (): Page => $this->world->pages->create(World::WIKI, 'alice', 'Other', World::doc('x'), categories: ['a|b']));
        self::assertNull($this->world->repository->findBySlug(World::WIKI, 'other'));
    }

    public function testNoPageDeeperThanTheLevels(): void
    {
        $world = new World(new Levels([], 1));
        $top = $world->pages->create(World::WIKI, 'alice', 'Top', World::doc('x'));
        $child = $world->pages->create(World::WIKI, 'alice', 'Child', World::doc('x'), $top->id());

        self::assertSame(1, $child->depth());
        self::assertThrown(MoveRefused::class, 'No page sits deeper than 1 in this wiki.', static fn (): Page => $world->pages->create(World::WIKI, 'alice', 'Grandchild', World::doc('x'), $child->id()));
    }

    public function testAPageHoldsTheMostChildren(): void
    {
        $repository = new InMemoryWikiRepository();
        $world = new World(repository: $repository);
        $top = $world->pages->create(World::WIKI, 'alice', 'Top', World::doc('x'));

        for ($i = 0; $i < Pages::MAX_CHILDREN; ++$i) {
            $child = new Page(\sprintf('01JKC%021d', $i), World::WIKI, 'Child '.$i, $world->clock->now());
            $child->place($top->id(), 1, $i);
            $repository->save($child);
        }

        self::assertThrown(MoveRefused::class, 'A page holds at most 1000 children.', static fn (): Page => $world->pages->create(World::WIKI, 'alice', 'One more', World::doc('x'), $top->id()));
    }

    public function testCreatingTakesBackTheSlugOfARedirect(): void
    {
        $page = $this->world->pages->create(World::WIKI, 'alice', 'Old', World::doc('x'));
        $this->world->pages->rename($page->id(), 'mod', 'New');
        self::assertNotNull($this->world->repository->redirect(World::WIKI, 'old'));

        $this->world->pages->create(World::WIKI, 'alice', 'Old', World::doc('y'));

        self::assertNull($this->world->repository->redirect(World::WIKI, 'old'));
    }

    public function testEditingAddsARevision(): void
    {
        $page = $this->world->pages->create(World::WIKI, 'alice', 'Page', World::doc('One [[A]]'));
        $this->world->events->take();
        $this->world->clock->modify('+1 hour');

        $revision = $this->world->pages->edit($page->id(), 'bob', World::doc('Two [[B]]'), 1, 'Rewrote');

        self::assertSame(2, $revision->number());
        self::assertSame('bob', $revision->author());
        self::assertSame('Rewrote', $revision->summary());
        self::assertNull($revision->restoredFrom());
        self::assertSame(2, $page->latestRevision());
        self::assertEquals($this->world->clock->now(), $page->updatedAt());
        self::assertSame(['b'], array_map(static fn (Link $link): string => $link->targetSlug(), $this->world->repository->linksFrom($page->id())));
        self::assertEquals([new PageRevised($page->id(), 2, 'bob')], $this->world->events->take());
    }

    public function testAnEditWithoutChangeKeepsTheLatestRevision(): void
    {
        $page = $this->world->pages->create(World::WIKI, 'alice', 'Page', World::doc('One'));
        $this->world->events->take();

        $revision = $this->world->pages->edit($page->id(), 'bob', World::doc('One'), 1);

        self::assertSame(1, $revision->number());
        self::assertSame('alice', $revision->author());
        self::assertSame([], $this->world->events->take());
    }

    public function testAnEditOnAnOlderRevisionIsRefused(): void
    {
        $page = $this->world->pages->create(World::WIKI, 'alice', 'Page', World::doc('One'));
        $this->world->pages->edit($page->id(), 'bob', World::doc('Two'), 1);

        self::assertThrown(PageConflict::class, 'The edit was made on revision 1; the page is at revision 2.', fn (): Revision => $this->world->pages->edit($page->id(), 'cy', World::doc('Three'), 1));
        self::assertThrown(PageConflict::class, 'The edit was made on revision 3', fn (): Revision => $this->world->pages->edit($page->id(), 'cy', World::doc('Three'), 3));
    }

    /**
     * An autosave amends the latest revision under the same number: the fingerprint of the content read tells the edit
     * made on it from one made on the content amended since.
     */
    public function testAnEditMadeBeforeAnAutosaveIsRefused(): void
    {
        $page = $this->world->pages->create(World::WIKI, 'alice', 'Page', World::doc('One'));
        $read = $this->world->repository->revision($page->id(), 1)?->fingerprint();
        $amended = $this->world->pages->autosave($page->id(), 'alice', static fn (): Document => World::doc('One and more'));
        self::assertSame(1, $amended->number());
        $this->world->events->take();

        self::assertThrown(PageConflict::class, 'Revision 1 was amended since the edit was made on it.', fn (): Revision => $this->world->pages->edit($page->id(), 'bob', World::doc('Bob'), 1, '', $read));
        self::assertSame(1, $page->latestRevision());
        self::assertSame([], $this->world->events->take());
        self::assertSame(1, $this->world->pages->edit($page->id(), 'bob', World::doc('One and more'), 1, '', $read)->number(), 'An edit that changes nothing overwrites nothing.');
        self::assertSame(2, $this->world->pages->edit($page->id(), 'bob', World::doc('Bob'), 1, '', $amended->fingerprint())->number());
    }

    public function testAProtectedPageIsEditedByModeratorsOnly(): void
    {
        $page = $this->world->pages->create(World::WIKI, 'alice', 'Page', World::doc('One'));
        $this->world->events->take();
        $this->world->pages->protect($page->id(), 'mod');

        self::assertTrue($page->isProtected());
        self::assertEquals([new PageProtected($page->id(), 'mod', true)], $this->world->events->take());
        self::assertThrown(ActionNotAllowed::class, '"edit_protected"', fn (): Revision => $this->world->pages->edit($page->id(), 'alice', World::doc('Two'), 1));
        self::assertSame(2, $this->world->pages->edit($page->id(), 'mod', World::doc('Two'), 1)->number());
        self::assertThrown(ActionNotAllowed::class, '"protect"', fn (): Page => $this->world->pages->protect($page->id(), 'alice', false));

        $this->world->events->take();
        $this->world->pages->protect($page->id(), 'mod', false);
        self::assertFalse($page->isProtected());
        self::assertEquals([new PageProtected($page->id(), 'mod', false)], $this->world->events->take());
        self::assertSame(3, $this->world->pages->edit($page->id(), 'alice', World::doc('Three'), 2)->number());
    }

    public function testAVisitorNeverEdits(): void
    {
        self::assertThrown(ActionNotAllowed::class, '"edit"', fn () => new WikiAccess($this->world->repository, new RulesPolicy())->allow(WikiAction::Edit, null, World::WIKI));
        $page = $this->world->pages->create(World::WIKI, 'alice', 'Page', World::doc('x'));
        self::assertTrue(new WikiAccess($this->world->repository, new RulesPolicy())->readable(null, $page));
    }

    public function testAutosavesAmendTheAuthorsLatestRevisionWithinTheWindow(): void
    {
        $page = $this->world->pages->create(World::WIKI, 'alice', 'Page', World::doc('One'));
        $this->world->events->take();
        $this->world->clock->modify('+300 seconds');

        $revision = $this->world->pages->autosave($page->id(), 'alice', static fn (Document $content): Document => World::doc('One [[Two]]'));

        self::assertSame(1, $revision->number());
        self::assertStringContainsString('[[Two]]', $revision->content());
        self::assertEquals($this->world->clock->now(), $revision->savedAt());
        self::assertEquals($this->world->clock->now(), $page->updatedAt());
        self::assertSame(['two'], array_map(static fn (Link $link): string => $link->targetSlug(), $this->world->repository->linksFrom($page->id())));
        self::assertEquals([new PageRevised($page->id(), 1, 'alice')], $this->world->events->take());

        $this->world->clock->modify('+301 seconds');
        self::assertSame(2, $this->world->pages->autosave($page->id(), 'alice', static fn (Document $content): Document => World::doc('Three'))->number());
        self::assertSame(3, $this->world->pages->autosave($page->id(), 'bob', static fn (Document $content): Document => World::doc('Four'))->number());
        self::assertSame(3, $this->world->pages->autosave($page->id(), 'bob', static fn (Document $content): Document => World::doc('Four'))->number());
        self::assertSame('Four', $this->world->content->texts($this->world->content->decode($this->world->repository->revision($page->id(), 3)?->content() ?? ''))[0]);
    }

    public function testAutosavesReceiveTheLatestContent(): void
    {
        $page = $this->world->pages->create(World::WIKI, 'alice', 'Page', World::doc('One'));
        $seen = [];

        $this->world->pages->autosave($page->id(), 'alice', function (Document $content) use (&$seen): Document {
            $seen = $this->world->content->texts($content);

            return $content;
        });

        self::assertSame(['One'], $seen);
    }

    public function testAutosavesNeverAmendARestoredRevisionNorWithoutAWindow(): void
    {
        $page = $this->world->pages->create(World::WIKI, 'alice', 'Page', World::doc('One'));
        $this->world->pages->edit($page->id(), 'alice', World::doc('Two'), 1);
        $this->world->pages->restore($page->id(), 'alice', 1);

        self::assertSame(4, $this->world->pages->autosave($page->id(), 'alice', static fn (): Document => World::doc('Five'))->number());

        $world = new World(coalesceSeconds: 0);
        $other = $world->pages->create(World::WIKI, 'alice', 'Page', World::doc('One'));
        self::assertSame(2, $world->pages->autosave($other->id(), 'alice', static fn (): Document => World::doc('Two'))->number());
    }

    public function testTheWindowOfTheAutosaves(): void
    {
        $access = new WikiAccess(new InMemoryWikiRepository(), new RulesPolicy());
        $clock = new MockClock();

        self::assertInstanceOf(Pages::class, new Pages($access, new Content(), new Levels(), $clock, null, 0));
        self::assertInstanceOf(Pages::class, new Pages($access, new Content(), new Levels(), $clock, null, 3_600));
        self::assertThrown(InvalidWiki::class, 'The window of the autosaves is 0 to 3600 seconds.', static fn (): Pages => new Pages($access, new Content(), new Levels(), $clock, null, -1));
        self::assertThrown(InvalidWiki::class, 'The window of the autosaves is 0 to 3600 seconds.', static fn (): Pages => new Pages($access, new Content(), new Levels(), $clock, null, 3_601));
    }

    public function testAutosavesAreEdits(): void
    {
        $page = $this->world->pages->create(World::WIKI, 'alice', 'Page', World::doc('One'));

        self::assertThrown(ActionNotAllowed::class, '"edit"', fn (): Revision => $this->world->pages->autosave($page->id(), 'reader', static fn (Document $content): Document => $content));
    }

    public function testRestoringARevision(): void
    {
        $page = $this->world->pages->create(World::WIKI, 'alice', 'Page', World::doc('One'));
        $this->world->pages->edit($page->id(), 'bob', World::doc('Two'), 1);
        $this->world->events->take();

        $revision = $this->world->pages->restore($page->id(), 'cy', 1, 'Back');

        self::assertSame([3, 1, 'cy', 'Back'], [$revision->number(), $revision->restoredFrom(), $revision->author(), $revision->summary()]);
        self::assertSame($this->world->repository->revision($page->id(), 1)?->content(), $revision->content());
        self::assertEquals([new PageRevised($page->id(), 3, 'cy', 1)], $this->world->events->take());
        self::assertSame($revision, $this->world->pages->restore($page->id(), 'cy', 1));
        self::assertThrown(RevisionNotFound::class, 'has no revision 9', fn (): Revision => $this->world->pages->restore($page->id(), 'cy', 9));
        self::assertThrown(ActionNotAllowed::class, '"edit"', fn (): Revision => $this->world->pages->restore($page->id(), 'reader', 2));
    }

    public function testRenamingLeavesARedirect(): void
    {
        $page = $this->world->pages->create(World::WIKI, 'alice', 'Old title', World::doc('x'));
        $this->world->events->take();
        $this->world->clock->modify('+1 minute');

        $this->world->pages->rename($page->id(), 'mod', 'New title');

        self::assertSame(['New title', 'new-title'], [$page->title(), $page->slug()]);
        self::assertEquals($this->world->clock->now(), $page->updatedAt());
        self::assertSame($page->id(), $this->world->repository->redirect(World::WIKI, 'old-title')?->pageId());
        self::assertSame($page, $this->world->repository->findBySlug(World::WIKI, 'new-title'));
        self::assertEquals([new PageMoved($page->id(), 'mod', 'old-title')], $this->world->events->take());
    }

    public function testRenamingWithTheSameSlugLeavesNoRedirect(): void
    {
        $page = $this->world->pages->create(World::WIKI, 'alice', 'Title', World::doc('x'));
        $this->world->events->take();

        $this->world->pages->rename($page->id(), 'mod', 'TITLE');

        self::assertSame('TITLE', $page->title());
        self::assertSame([], $this->world->repository->redirectsTo($page->id()));
        self::assertEquals([new PageMoved($page->id(), 'mod')], $this->world->events->take());
    }

    public function testRenamingBackTakesTheRedirectBack(): void
    {
        $page = $this->world->pages->create(World::WIKI, 'alice', 'One', World::doc('x'));
        $this->world->pages->rename($page->id(), 'mod', 'Two');
        $this->world->pages->rename($page->id(), 'mod', 'One');

        self::assertNull($this->world->repository->redirect(World::WIKI, 'one'));
        self::assertSame($page->id(), $this->world->repository->redirect(World::WIKI, 'two')?->pageId());
    }

    public function testRenamingIsRefused(): void
    {
        $page = $this->world->pages->create(World::WIKI, 'alice', 'One', World::doc('x'));
        $this->world->pages->create(World::WIKI, 'alice', 'Two', World::doc('x'));

        self::assertThrown(PageConflict::class, 'A page of the wiki holds the slug "two" already.', fn (): Page => $this->world->pages->rename($page->id(), 'mod', 'Two'));
        self::assertSame('One', $page->title());
        self::assertThrown(ActionNotAllowed::class, '"move"', fn (): Page => $this->world->pages->rename($page->id(), 'alice', 'Three'));
        self::assertThrown(InvalidWiki::class, 'A title', fn (): Page => $this->world->pages->rename($page->id(), 'mod', 'a|b'));
    }

    public function testRenamingToAnotherSlugCreatesItsTitle(): void
    {
        $page = $this->world->pages->create(World::WIKI, 'alice', 'Draft', World::doc('x'));
        $this->world->policy->kept = ['algebra', 'draft'];

        self::assertThrown(ActionNotAllowed::class, '"create"', fn (): Page => $this->world->pages->rename($page->id(), 'mod', 'Algebra'));
        self::assertSame('draft', $page->slug());
        self::assertSame('DRAFT', $this->world->pages->rename($page->id(), 'mod', 'DRAFT')->title());
    }

    public function testMovingAPageWithItsSubtree(): void
    {
        $a = $this->world->pages->create(World::WIKI, 'alice', 'A', World::doc('x'));
        $b = $this->world->pages->create(World::WIKI, 'alice', 'B', World::doc('x'));
        $child = $this->world->pages->create(World::WIKI, 'alice', 'Child', World::doc('x'), $b->id());
        $grandchild = $this->world->pages->create(World::WIKI, 'alice', 'Grandchild', World::doc('x'), $child->id());
        $this->world->events->take();

        $this->world->pages->move($b->id(), 'mod', $a->id());

        self::assertSame([$a->id(), 1, 0], [$b->parentId(), $b->depth(), $b->position()]);
        self::assertSame([$b->id(), 2, 0], [$child->parentId(), $child->depth(), $child->position()]);
        self::assertSame([$child->id(), 3, 0], [$grandchild->parentId(), $grandchild->depth(), $grandchild->position()]);
        self::assertEquals([new PageMoved($b->id(), 'mod')], $this->world->events->take());

        $this->world->pages->move($child->id(), 'mod', null);

        self::assertSame([null, 0, 1], [$child->parentId(), $child->depth(), $child->position()]);
        self::assertSame(1, $grandchild->depth());
        self::assertSame(0, $a->position());
    }

    public function testMovingBeforeOrAfterASibling(): void
    {
        $one = $this->world->pages->create(World::WIKI, 'alice', 'One', World::doc('x'));
        $two = $this->world->pages->create(World::WIKI, 'alice', 'Two', World::doc('x'));
        $three = $this->world->pages->create(World::WIKI, 'alice', 'Three', World::doc('x'));
        $order = fn (): array => array_map(static fn (Page $page): string => $page->title(), $this->world->repository->children(World::WIKI, null, 10));

        $this->world->pages->move($three->id(), 'mod', null, before: $one->id());
        self::assertSame(['Three', 'One', 'Two'], $order());
        self::assertSame([0, 1, 2], [$three->position(), $one->position(), $two->position()]);

        $this->world->pages->move($three->id(), 'mod', null, after: $two->id());
        self::assertSame(['One', 'Two', 'Three'], $order());

        $this->world->pages->move($one->id(), 'mod', null, after: $two->id());
        self::assertSame(['Two', 'One', 'Three'], $order());

        $this->world->pages->move($three->id(), 'mod', null, before: $one->id());
        self::assertSame(['Two', 'Three', 'One'], $order());

        $this->world->pages->move($two->id(), 'mod', null);
        self::assertSame(['Three', 'One', 'Two'], $order());
    }

    public function testMovingIsRefused(): void
    {
        $world = new World(new Levels([], 2));
        $a = $world->pages->create(World::WIKI, 'alice', 'A', World::doc('x'));
        $b = $world->pages->create(World::WIKI, 'alice', 'B', World::doc('x'), $a->id());
        $c = $world->pages->create(World::WIKI, 'alice', 'C', World::doc('x'), $b->id());
        $d = $world->pages->create(World::WIKI, 'alice', 'D', World::doc('x'));
        $e = $world->pages->create(World::WIKI, 'alice', 'E', World::doc('x'), $d->id());
        $other = $world->pages->create('course-2', 'alice', 'Other', World::doc('x'));

        self::assertThrown(MoveRefused::class, 'A page goes under neither itself nor one of its descendants.', static fn (): Page => $world->pages->move($a->id(), 'mod', $a->id()));
        self::assertThrown(MoveRefused::class, 'A page goes under neither itself nor one of its descendants.', static fn (): Page => $world->pages->move($a->id(), 'mod', $c->id()));
        self::assertThrown(MoveRefused::class, 'No page sits deeper than 2 in this wiki.', static fn (): Page => $world->pages->move($b->id(), 'mod', $e->id()));
        self::assertThrown(MoveRefused::class, 'No page sits deeper than 2 in this wiki.', static fn (): Page => $world->pages->move($d->id(), 'mod', $b->id()));
        self::assertThrown(MoveRefused::class, 'A page and its parent are in the same wiki.', static fn (): Page => $world->pages->move($d->id(), 'mod', $other->id()));
        self::assertThrown(MoveRefused::class, 'The sibling named is not under the parent the page goes to.', static fn (): Page => $world->pages->move($d->id(), 'mod', null, before: $e->id()));
        self::assertThrown(MoveRefused::class, 'The sibling named is not under the parent the page goes to.', static fn (): Page => $world->pages->move($d->id(), 'mod', null, after: $d->id()));
        self::assertThrown(InvalidWiki::class, 'A page goes before a sibling, or after one, not both.', static fn (): Page => $world->pages->move($d->id(), 'mod', null, $a->id(), $a->id()));
        self::assertThrown(ActionNotAllowed::class, '"move"', static fn (): Page => $world->pages->move($d->id(), 'alice', null));
        self::assertSame([null, 0], [$d->parentId(), $d->depth()]);

        $world->pages->move($e->id(), 'mod', $b->id());
        self::assertSame(2, $e->depth());
    }

    public function testMovingCarriesAtMostTheLargestSubtree(): void
    {
        $repository = new InMemoryWikiRepository();
        $world = new World(new Levels([], 3), repository: $repository);
        $top = $world->pages->create(World::WIKI, 'alice', 'Top', World::doc('x'));
        $parents = [];

        for ($p = 0; $p < 2; ++$p) {
            $parent = new Page(\sprintf('01JKD%021d', $p), World::WIKI, 'Parent '.$p, $world->clock->now());
            $parent->place($top->id(), 1, $p);
            $repository->save($parent);
            $parents[] = $parent;
        }

        for ($i = 0; $i < Pages::MAX_SUBTREE - 2; ++$i) {
            $child = new Page(\sprintf('01JKC%021d', $i), World::WIKI, 'Child '.$i, $world->clock->now());
            $child->place($parents[$i % 2]->id(), 2, intdiv($i, 2));
            $repository->save($child);
        }

        $world->pages->move($top->id(), 'mod', null);
        $extra = new Page('01JKE000000000000000000000', World::WIKI, 'Extra', $world->clock->now());
        $extra->place($parents[0]->id(), 2, 999);

        $repository->save($extra);

        self::assertThrown(MoveRefused::class, 'A page moves with at most 1000 descendants.', static fn (): Page => $world->pages->move($top->id(), 'mod', null));
    }

    public function testDeletingAPageHandsItsChildrenToItsParent(): void
    {
        $top = $this->world->pages->create(World::WIKI, 'alice', 'Top', World::doc('x'));
        $before = $this->world->pages->create(World::WIKI, 'alice', 'Before', World::doc('x'), $top->id());
        $gone = $this->world->pages->create(World::WIKI, 'alice', 'Gone', World::doc('x'), $top->id());
        $after = $this->world->pages->create(World::WIKI, 'alice', 'After', World::doc('x'), $top->id());
        $c1 = $this->world->pages->create(World::WIKI, 'alice', 'C1', World::doc('x'), $gone->id());
        $c2 = $this->world->pages->create(World::WIKI, 'alice', 'C2', World::doc('x'), $gone->id());
        $deep = $this->world->pages->create(World::WIKI, 'alice', 'Deep', World::doc('x'), $c1->id());
        $this->world->pages->rename($gone->id(), 'mod', 'Gone again');
        $this->world->events->take();

        $this->world->pages->delete($gone->id(), 'mod');

        self::assertNull($this->world->repository->find($gone->id()));
        self::assertNull($this->world->repository->revision($gone->id(), 1));
        self::assertNull($this->world->repository->redirect(World::WIKI, 'gone'));
        self::assertSame(['Before', 'C1', 'C2', 'After'], array_map(static fn (Page $page): string => $page->title(), $this->world->repository->children(World::WIKI, $top->id(), 10)));
        self::assertSame([0, 1, 2, 3], [$before->position(), $c1->position(), $c2->position(), $after->position()]);
        self::assertSame([$top->id(), 1], [$c1->parentId(), $c1->depth()]);
        self::assertSame([$c1->id(), 2], [$deep->parentId(), $deep->depth()]);
        self::assertEquals([new PageDeleted($gone->id(), World::WIKI, 'mod')], $this->world->events->take());
        self::assertThrown(ActionNotAllowed::class, '"delete"', fn () => $this->world->pages->delete($top->id(), 'alice'));
    }

    public function testDeletingKeepsTheMostChildren(): void
    {
        $repository = new InMemoryWikiRepository();
        $world = new World(repository: $repository);
        $gone = $world->pages->create(World::WIKI, 'alice', 'Gone', World::doc('x'));
        $world->pages->create(World::WIKI, 'alice', 'Sibling', World::doc('x'));

        for ($i = 0; $i < Pages::MAX_CHILDREN - 1; ++$i) {
            $child = new Page(\sprintf('01JKC%021d', $i), World::WIKI, 'Child '.$i, $world->clock->now());
            $child->place($gone->id(), 1, $i);
            $repository->save($child);
        }

        $world->pages->delete($gone->id(), 'mod');
        self::assertSame(Pages::MAX_CHILDREN, $repository->countChildren(World::WIKI, null));

        $more = $world->pages->create(World::WIKI, 'alice', 'More', World::doc('x'), $repository->children(World::WIKI, null, 1)[0]->id());
        $world->pages->create(World::WIKI, 'alice', 'Even more', World::doc('x'), $more->parentId());
        self::assertThrown(MoveRefused::class, 'A page holds at most 1000 children.', static fn () => $world->pages->delete((string) $more->parentId(), 'mod'));
    }

    public function testCategorizing(): void
    {
        $page = $this->world->pages->create(World::WIKI, 'alice', 'Page', World::doc('x'), categories: ['Old']);

        $filed = $this->world->pages->categorize($page->id(), 'bob', ['New', 'Other', 'NEW']);

        self::assertSame(['New', 'Other'], array_map(static fn (Category $category): string => $category->name(), $filed));
        self::assertEquals($filed, $this->world->repository->categoriesOf($page->id()));
        self::assertThrown(ActionNotAllowed::class, '"edit"', fn (): array => $this->world->pages->categorize($page->id(), 'reader', []));
    }
}
