<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Application;

use Phil\WikiBundle\Application\PageView;
use Phil\WikiBundle\Application\WikiPages;
use Phil\WikiBundle\Domain\Exception\ActionNotAllowed;
use Phil\WikiBundle\Domain\Exception\InvalidWiki;
use Phil\WikiBundle\Domain\Exception\PageNotFound;
use Phil\WikiBundle\Domain\Exception\RevisionNotFound;
use Phil\WikiBundle\Domain\Model\Category;
use Phil\WikiBundle\Domain\Model\Link;
use Phil\WikiBundle\Domain\Model\Page;
use Phil\WikiBundle\Domain\Model\Redirect;
use Phil\WikiBundle\Domain\ValueObject\WantedPage;
use Phil\WikiBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\WikiBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WikiPages::class)]
#[CoversClass(PageView::class)]
final class WikiPagesTest extends TestCase
{
    use AssertsThrown;

    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
    }

    public function testOpeningAPageBySlugOrTitle(): void
    {
        $page = $this->world->pages->create(World::WIKI, 'alice', 'Économie', World::doc('x'));
        $view = $this->world->wiki->open(World::WIKI, 'economie');

        self::assertSame($page, $view->page);
        self::assertSame(1, $view->revision->number());
        self::assertSame('book', $view->level);
        self::assertNull($view->redirectedFrom);
        self::assertSame($page, $this->world->wiki->open(World::WIKI, 'ÉCONOMIE', 'bob')->page);
        self::assertSame($page, $this->world->wiki->get($page->id())->page);
    }

    public function testOpeningAFormerSlug(): void
    {
        $page = $this->world->pages->create(World::WIKI, 'alice', 'Old', World::doc('x'));
        $this->world->pages->rename($page->id(), 'mod', 'New');

        $view = $this->world->wiki->open(World::WIKI, 'Old');

        self::assertSame($page, $view->page);
        self::assertSame('old', $view->redirectedFrom);
    }

    public function testWhatCannotBeOpened(): void
    {
        $page = $this->world->pages->create(World::WIKI, 'alice', 'Secret', World::doc('x'));
        $this->world->policy->hidden = ['secret'];

        self::assertThrown(PageNotFound::class, 'No page goes by "Missing".', fn (): PageView => $this->world->wiki->open(World::WIKI, 'Missing'));
        self::assertThrown(PageNotFound::class, 'No page goes by "???".', fn (): PageView => $this->world->wiki->open(World::WIKI, '???'));
        self::assertThrown(ActionNotAllowed::class, '"read"', fn (): PageView => $this->world->wiki->open(World::WIKI, 'secret', 'alice'));
        self::assertSame($page, $this->world->wiki->open(World::WIKI, 'secret', 'mod')->page);
        self::assertThrown(InvalidWiki::class, 'A wiki', fn (): PageView => $this->world->wiki->open('-', 'secret'));

        $this->world->repository->saveRedirect(new Redirect(World::WIKI, 'dangling', '01JKP00000000000000000000Z'));
        self::assertThrown(PageNotFound::class, 'No page goes by "dangling".', fn (): PageView => $this->world->wiki->open(World::WIKI, 'dangling'));

        $bare = new Page('01JKP00000000000000000000Y', World::WIKI, 'Bare', $this->world->clock->now());
        $this->world->repository->save($bare);
        self::assertThrown(RevisionNotFound::class, 'has no revision 0', fn (): PageView => $this->world->wiki->get($bare->id()));
    }

    public function testAncestorsAndChildren(): void
    {
        $book = $this->world->pages->create(World::WIKI, 'alice', 'Book', World::doc('x'));
        $chapter = $this->world->pages->create(World::WIKI, 'alice', 'Chapter', World::doc('x'), $book->id());
        $page = $this->world->pages->create(World::WIKI, 'alice', 'Page', World::doc('x'), $chapter->id());
        $hidden = $this->world->pages->create(World::WIKI, 'alice', 'Hidden', World::doc('x'), $chapter->id());
        $last = $this->world->pages->create(World::WIKI, 'alice', 'Last', World::doc('x'), $chapter->id());
        $this->world->policy->hidden = ['hidden'];

        self::assertSame([$book, $chapter], $this->world->wiki->ancestors($page->id()));
        self::assertSame([], $this->world->wiki->ancestors($book->id()));
        self::assertSame([$page, $last], $this->world->wiki->children(World::WIKI, $chapter->id()));
        self::assertSame([$page, $hidden, $last], $this->world->wiki->children(World::WIKI, $chapter->id(), 'mod'));
        self::assertSame([$page], $this->world->wiki->children(World::WIKI, $chapter->id(), limit: 1));
        self::assertSame([$book], $this->world->wiki->children(World::WIKI, null));
        self::assertSame('page', $this->world->wiki->levelOf($page));
        $deep = new Page('01JKP00000000000000000000X', 'w', 'Deep', $this->world->clock->now());
        $deep->place(null, 3, 0);
        self::assertNull($this->world->wiki->levelOf($deep));
        self::assertThrown(InvalidWiki::class, 'A listing returns 1 to 200 rows', fn (): array => $this->world->wiki->children(World::WIKI, null, limit: 0));
        self::assertThrown(ActionNotAllowed::class, '"read"', fn (): array => $this->world->wiki->ancestors($hidden->id(), 'alice'));
        self::assertThrown(ActionNotAllowed::class, '"read"', fn (): array => $this->world->wiki->children(World::WIKI, $hidden->id(), 'alice'));

        $this->world->repository->remove($book);
        self::assertSame([$chapter], $this->world->wiki->ancestors($page->id()));
    }

    public function testBacklinksHoldOnlyReadablePages(): void
    {
        $target = $this->world->pages->create(World::WIKI, 'alice', 'Target', World::doc('x'));
        $b = $this->world->pages->create(World::WIKI, 'alice', 'B', World::doc('[[Target]]'));
        $hidden = $this->world->pages->create(World::WIKI, 'alice', 'Hidden', World::doc('[[Target]]'));
        $a = $this->world->pages->create(World::WIKI, 'alice', 'A', World::doc('[[Former]]'));
        $this->world->pages->create(World::WIKI, 'alice', 'Unrelated', World::doc('[[Elsewhere]]'));
        $this->world->pages->rename($target->id(), 'mod', 'Former');
        $this->world->pages->rename($target->id(), 'mod', 'Target');
        $this->world->policy->hidden = ['hidden'];

        self::assertSame([$a, $b], $this->world->wiki->backlinks($target->id()));
        self::assertSame([$a, $b, $hidden], $this->world->wiki->backlinks($target->id(), 'mod'));
        self::assertSame([$b], $this->world->wiki->backlinks($target->id(), limit: 1, offset: 1));
        self::assertSame([], $this->world->wiki->backlinks($target->id(), offset: 2));
    }

    public function testAFilteredListingReadsOnPastTheHiddenPages(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            $this->world->pages->create(World::WIKI, 'alice', 'Hidden '.$i, World::doc('x'));
        }

        $visible = $this->world->pages->create(World::WIKI, 'alice', 'Visible', World::doc('x'));
        $this->world->policy->hidden = array_map(static fn (int $i): string => 'hidden-'.$i, range(0, 4));

        self::assertSame([$visible], $this->world->wiki->orphans(World::WIKI, limit: 2));
        self::assertSame([$visible], $this->world->wiki->orphans(World::WIKI, limit: 1));
    }

    public function testAWantedTitleCountsOnlyTheLinksOfReadablePages(): void
    {
        $this->world->pages->create(World::WIKI, 'alice', 'Open', World::doc('[[Shared]]'));
        $this->world->pages->create(World::WIKI, 'alice', 'Secret', World::doc('[[Shared]] [[Merger plan]]'));
        $this->world->policy->hidden = ['secret'];

        self::assertEquals([new WantedPage('shared', 'Shared', 1)], $this->world->wiki->wanted(World::WIKI, 'alice'));
        self::assertEquals([new WantedPage('shared', 'Shared', 2), new WantedPage('merger-plan', 'Merger plan', 1)], $this->world->wiki->wanted(World::WIKI, 'mod'));
    }

    public function testTheWantedTitlesReadAtMostTheMostSources(): void
    {
        for ($i = 0; $i <= WikiPages::MAX_SCAN; ++$i) {
            $page = new Page(\sprintf('01JKC%021d', $i), World::WIKI, \sprintf('Source %04d', $i), $this->world->clock->now());
            $this->world->repository->save($page);
            $this->world->repository->replaceLinks($page->id(), [new Link($page->id(), World::WIKI, \sprintf('missing-%04d', $i), \sprintf('Missing %04d', $i))]);
        }

        $wanted = $this->world->wiki->wanted(World::WIKI, limit: 200, offset: 800);

        self::assertCount(200, $wanted);
        self::assertSame('missing-0999', $wanted[199]->slug);
        self::assertSame([], $this->world->wiki->wanted(World::WIKI, limit: 1, offset: WikiPages::MAX_SCAN));
    }

    public function testAFilteredListingStopsAtTheMostRead(): void
    {
        for ($i = 0; $i < 1_001; ++$i) {
            $page = new Page(\sprintf('01JKC%021d', $i), World::WIKI, \sprintf('Hidden %04d', $i), $this->world->clock->now());
            $page->place('01JKZ00000000000000000000Z', 1, $i);
            $this->world->repository->save($page);
        }

        $this->world->pages->create(World::WIKI, 'alice', 'Visible', World::doc('x'));
        $this->world->policy->hidden = array_map(static fn (int $i): string => \sprintf('hidden-%04d', $i), range(0, 1_000));

        self::assertSame([], $this->world->wiki->orphans(World::WIKI, limit: 200));
        self::assertSame('Hidden 0999', $this->world->wiki->orphans(World::WIKI, 'mod', limit: 1, offset: 999)[0]->title());
        self::assertSame([], $this->world->wiki->orphans(World::WIKI, 'mod', limit: 1, offset: 1_000));
    }

    public function testRecentCategoryOrphansAndWanted(): void
    {
        $one = $this->world->pages->create(World::WIKI, 'alice', 'One', World::doc('[[Two]] [[Missing]]'), categories: ['Course']);
        $this->world->clock->modify('+1 minute');
        $two = $this->world->pages->create(World::WIKI, 'alice', 'Two', World::doc('[[Missing]] [[Other missing]]'), categories: ['course']);

        self::assertSame([$two, $one], $this->world->wiki->recent(World::WIKI));
        self::assertSame([$one], $this->world->wiki->recent(World::WIKI, offset: 1));
        self::assertSame([$one, $two], $this->world->wiki->category(World::WIKI, 'COURSE'));
        self::assertSame(['Course'], array_map(static fn (Category $category): string => $category->name(), $this->world->wiki->categoriesOf($one->id())));
        self::assertSame([$one], $this->world->wiki->orphans(World::WIKI));
        self::assertEquals([new WantedPage('missing', 'Missing', 2), new WantedPage('other-missing', 'Other missing', 1)], $this->world->wiki->wanted(World::WIKI));
        self::assertEquals([new WantedPage('other-missing', 'Other missing', 1)], $this->world->wiki->wanted(World::WIKI, offset: 1));
        self::assertThrown(InvalidWiki::class, 'A category', fn (): array => $this->world->wiki->category(World::WIKI, ''));
        self::assertThrown(InvalidWiki::class, 'A listing', fn (): array => $this->world->wiki->wanted(World::WIKI, limit: 201));
    }

    public function testSuggestionsForAMistypedTitle(): void
    {
        $algebra = $this->world->pages->create(World::WIKI, 'alice', 'Algebra', World::doc('x'));
        $algebras = $this->world->pages->create(World::WIKI, 'alice', 'Algebras', World::doc('x'));
        $this->world->pages->create(World::WIKI, 'alice', 'Algorithm', World::doc('x'));
        $this->world->pages->create(World::WIKI, 'alice', 'Hidden Algebre', World::doc('x'));

        $ab = $this->world->pages->create(World::WIKI, 'alice', 'Ab', World::doc('x'));

        self::assertSame([$algebra], $this->world->wiki->suggest(World::WIKI, 'Algebr'));
        self::assertSame([$algebra], $this->world->wiki->suggest(World::WIKI, 'Algebrax', limit: 1));
        self::assertSame([$algebra, $algebras], $this->world->wiki->suggest(World::WIKI, 'Algebrax'));
        self::assertSame([], $this->world->wiki->suggest(World::WIKI, 'Algebra'));
        self::assertSame([], $this->world->wiki->suggest(World::WIKI, '???'));
        self::assertSame([$ab], $this->world->wiki->suggest(World::WIKI, 'Ax'));
        self::assertSame([], $this->world->wiki->suggest(World::WIKI, 'Xy'));
        self::assertSame([], $this->world->wiki->suggest(World::WIKI, 'Algexyz'));

        $this->world->policy->hidden = ['algebra'];
        self::assertSame([$algebras], $this->world->wiki->suggest(World::WIKI, 'Algebrax'));
    }
}
