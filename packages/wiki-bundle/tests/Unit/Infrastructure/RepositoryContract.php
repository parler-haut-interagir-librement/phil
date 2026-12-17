<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\WikiBundle\Domain\Contract\WikiRepositoryInterface;
use Phil\WikiBundle\Domain\Model\Category;
use Phil\WikiBundle\Domain\Model\Link;
use Phil\WikiBundle\Domain\Model\Page;
use Phil\WikiBundle\Domain\Model\Redirect;
use Phil\WikiBundle\Domain\Model\Revision;
use Phil\WikiBundle\Domain\ValueObject\WantedPage;
use Phil\WikiBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\TestCase;

/**
 * What every repository does, whatever keeps the rows.
 */
abstract class RepositoryContract extends TestCase
{
    protected const string P1 = '01JKP00000000000000000000A';

    protected const string P2 = '01JKP00000000000000000000B';

    protected const string P3 = '01JKP00000000000000000000C';

    protected const string P4 = '01JKP00000000000000000000D';

    abstract protected function store(): WikiRepositoryInterface;

    /** Forgets the objects loaded, so that the next reads come from the store. */
    abstract protected function refresh(): void;

    protected function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time.' UTC');
    }

    protected function page(string $id, string $title, ?string $parentId = null, int $position = 0, string $wiki = 'w', string $at = '2026-12-01 10:00'): Page
    {
        $page = new Page($id, $wiki, $title, $this->at($at));
        $page->place($parentId, null === $parentId ? 0 : 1, $position);
        $this->store()->save($page);

        return $page;
    }

    protected function revision(string $pageId, int $number, string $author = 'alice'): Revision
    {
        $revision = new Revision(\sprintf('01JKR%019d%02d', $number, crc32($pageId) % 100), $pageId, $number, $author, 'Title', '{"blocks":[]}', 'r'.$number, $this->at('2026-12-01 10:00'));
        $this->store()->saveRevision($revision);

        return $revision;
    }

    /**
     * @param list<Page> $pages
     *
     * @return list<string>
     */
    protected static function ids(array $pages): array
    {
        return array_map(static fn (Page $page): string => $page->id(), $pages);
    }

    public function testPagesBySlugAndIdentifier(): void
    {
        $this->page(self::P1, 'Algebra');
        $this->page(self::P2, 'Algebra', wiki: 'other');
        $this->refresh();

        self::assertSame('Algebra', $this->store()->find(self::P1)?->title());
        self::assertNull($this->store()->find(self::P3));
        self::assertSame(self::P1, $this->store()->findBySlug('w', 'algebra')?->id());
        self::assertSame(self::P2, $this->store()->findBySlug('other', 'algebra')?->id());
        self::assertNull($this->store()->findBySlug('w', 'geometry'));
    }

    public function testChildrenInTheirOrder(): void
    {
        $this->page(self::P1, 'Top');
        $this->page(self::P2, 'Second', self::P1, 1);
        $this->page(self::P3, 'First', self::P1, 0);
        $this->page(self::P4, 'Tie', self::P1, 1);
        $this->page('01JKP00000000000000000000E', 'Elsewhere', self::P1, 0, 'other');
        $this->refresh();

        self::assertSame([self::P3, self::P2, self::P4], self::ids($this->store()->children('w', self::P1, 10)));
        self::assertSame([self::P3, self::P2], self::ids($this->store()->children('w', self::P1, 2)));
        self::assertSame([self::P1], self::ids($this->store()->children('w', null, 10)));
        self::assertSame([self::P3, self::P2, self::P4], self::ids($this->store()->childrenOf('w', [self::P1, self::P3], 10)));
        self::assertSame([self::P3, self::P2], self::ids($this->store()->childrenOf('w', [self::P1], 2)));
        self::assertSame([self::P3], self::ids($this->store()->childrenOf('w', [self::P1], 1)));
        self::assertSame([], $this->store()->childrenOf('w', [], 10));
        self::assertSame([], $this->store()->childrenOf('w', [self::P1], 0));
        self::assertSame(['01JKP00000000000000000000E'], self::ids($this->store()->childrenOf('other', [self::P1, self::P3], 10)));
        self::assertSame(3, $this->store()->countChildren('w', self::P1));
        self::assertSame(1, $this->store()->countChildren('w', null));
        self::assertSame(0, $this->store()->countChildren('w', self::P3));
    }

    public function testRecentPages(): void
    {
        $this->page(self::P1, 'One', at: '2026-12-01 10:00');
        $this->page(self::P2, 'Two', at: '2026-12-01 12:00');
        $this->page(self::P3, 'Three', at: '2026-12-01 12:00');
        $this->page(self::P4, 'Other', wiki: 'other', at: '2026-12-01 13:00');
        $this->refresh();

        self::assertSame([self::P3, self::P2, self::P1], self::ids($this->store()->recent('w', 10, 0)));
        self::assertSame([self::P2], self::ids($this->store()->recent('w', 1, 1)));
    }

    public function testTitlesAndExistingSlugs(): void
    {
        $this->page(self::P1, 'Zeta');
        $this->page(self::P2, 'Alpha');
        $this->page(self::P3, '2026');
        $this->page(self::P4, 'Other', wiki: 'other');
        $this->store()->saveRedirect(new Redirect('w', 'former', self::P1));
        $this->refresh();

        $titles = $this->store()->titles('w', 10);
        self::assertSame(['2026', 'alpha', 'zeta'], array_map(strval(...), array_keys($titles)));
        self::assertSame(['2026', 'Alpha', 'Zeta'], array_values($titles));
        self::assertCount(2, $this->store()->titles('w', 2));
        self::assertSame([self::P3, self::P2, self::P1], self::ids($this->store()->bySlug('w', 10)));
        self::assertSame([self::P3, self::P2], self::ids($this->store()->bySlug('w', 2)));
        self::assertSame([self::P4], self::ids($this->store()->bySlug('other', 10)));
        self::assertSame(['zeta', 'former'], $this->store()->existingSlugs('w', ['zeta', 'missing', 'former', 'other']));
        self::assertSame([], $this->store()->existingSlugs('w', []));
        self::assertSame(['former', 'zeta'], $this->store()->existingSlugs('w', ['former', 'zeta']));
    }

    public function testRevisionsAndHistory(): void
    {
        $this->page(self::P1, 'Page');
        $this->revision(self::P1, 1);
        $this->revision(self::P1, 2, 'bob');
        $this->revision(self::P1, 3);
        $this->page(self::P2, 'Other');
        $this->revision(self::P2, 1);
        $this->refresh();

        self::assertSame('bob', $this->store()->revision(self::P1, 2)?->author());
        self::assertNull($this->store()->revision(self::P1, 4));
        self::assertSame([3, 2, 1], array_map(static fn (Revision $revision): int => $revision->number(), $this->store()->history(self::P1, 10, 0)));
        self::assertSame([2], array_map(static fn (Revision $revision): int => $revision->number(), $this->store()->history(self::P1, 1, 1)));

        self::assertSame(3, $this->store()->reassign('alice', 'ghost'));
        $this->refresh();
        self::assertSame('ghost', $this->store()->revision(self::P1, 1)?->author());
        self::assertSame('bob', $this->store()->revision(self::P1, 2)?->author());
        self::assertSame(0, $this->store()->reassign('alice', 'ghost'));
    }

    public function testAnAmendedRevisionIsSaved(): void
    {
        $this->page(self::P1, 'Page');
        $revision = $this->revision(self::P1, 1);
        $revision->amend('{"blocks":[{}]}', $this->at('2026-12-01 11:00'));
        $this->store()->saveRevision($revision);
        $this->refresh();

        self::assertSame('{"blocks":[{}]}', $this->store()->revision(self::P1, 1)?->content());
    }

    public function testAnErasedRevisionIsSavedEmptied(): void
    {
        $this->page(self::P1, 'Page');
        $revision = $this->revision(self::P1, 1);
        $revision->erase($this->at('2026-12-01 11:00'));
        $this->store()->saveRevision($revision);
        $this->refresh();

        $kept = $this->store()->revision(self::P1, 1);
        self::assertNotNull($kept);
        self::assertSame(['', '', '', '2026-12-01 11:00'], [$kept->content(), $kept->title(), $kept->summary(), $kept->erasedAt()?->format('Y-m-d H:i')]);
        self::assertTrue($kept->isErased());
    }

    public function testAnErasureBySeviceIsSaved(): void
    {
        $world = new World(coalesceSeconds: 0, repository: $this->store());
        $page = $world->pages->create(World::WIKI, 'alice', 'Page', World::doc('One'));
        $world->pages->edit($page->id(), 'bob', World::doc('Two'), 1);
        $world->pages->eraseRevision($page->id(), 'mod', 1);
        $this->refresh();

        self::assertTrue($this->store()->revision($page->id(), 1)?->isErased());
        self::assertFalse($this->store()->revision($page->id(), 2)?->isErased());
    }

    public function testLinksBacklinksOrphansAndWanted(): void
    {
        $this->page(self::P1, 'Beta');
        $this->page(self::P2, 'Alpha');
        $this->page(self::P3, 'Target');
        $this->page(self::P4, 'Lonely');
        $this->page('01JKP00000000000000000000E', 'Zed');
        $this->store()->saveRedirect(new Redirect('w', 'old-target', self::P3));
        $this->store()->replaceLinks(self::P1, [new Link(self::P1, 'w', 'target', 'Target'), new Link(self::P1, 'w', 'missing', 'Missing')]);
        $this->store()->replaceLinks(self::P2, [new Link(self::P2, 'w', 'old-target', 'Old target'), new Link(self::P2, 'w', 'missing', 'missing'), new Link(self::P2, 'w', 'gone', 'Gone')]);
        $this->store()->replaceLinks(self::P3, [new Link(self::P3, 'w', 'beta', 'Beta'), new Link(self::P3, 'w', 'alpha', 'Alpha')]);
        $this->refresh();

        self::assertSame(['missing', 'target'], array_map(static fn (Link $link): string => $link->targetSlug(), $this->store()->linksFrom(self::P1)));
        self::assertSame([self::P2, self::P1], self::ids($this->store()->linking('w', ['target', 'old-target'], 10, 0)));
        self::assertSame([self::P1], self::ids($this->store()->linking('w', ['target', 'old-target'], 1, 1)));
        self::assertSame([], $this->store()->linking('w', [], 10, 0));
        self::assertSame([], $this->store()->linking('other', ['target'], 10, 0));
        self::assertSame([self::P4, '01JKP00000000000000000000E'], self::ids($this->store()->orphans('w', 10, 0)));
        self::assertSame(['01JKP00000000000000000000E'], self::ids($this->store()->orphans('w', 1, 1)));
        $all = [self::P1, self::P2, self::P3];
        self::assertEquals([new WantedPage('missing', 'Missing', 2), new WantedPage('gone', 'Gone', 1)], $this->store()->wanted('w', $all, 10, 0));
        self::assertEquals([new WantedPage('gone', 'Gone', 1)], $this->store()->wanted('w', $all, 1, 1));
        self::assertEquals([new WantedPage('missing', 'Missing', 1)], $this->store()->wanted('w', [self::P1, self::P3], 10, 0));
        self::assertEquals([new WantedPage('gone', 'Gone', 1), new WantedPage('missing', 'missing', 1)], $this->store()->wanted('w', [self::P2, self::P3], 10, 0));
        self::assertSame([], $this->store()->wanted('w', [], 10, 0));
        self::assertSame([], $this->store()->wanted('other', $all, 10, 0));
        self::assertSame([self::P1, self::P2], self::ids($this->store()->wantedSources('w', 10, 0)));
        self::assertSame([self::P2], self::ids($this->store()->wantedSources('w', 1, 1)));
        self::assertSame([], $this->store()->wantedSources('other', 10, 0));

        $this->store()->replaceLinks(self::P1, [new Link(self::P1, 'w', 'target', 'Target')]);
        $this->refresh();
        self::assertSame(['target'], array_map(static fn (Link $link): string => $link->targetSlug(), $this->store()->linksFrom(self::P1)));
        self::assertEquals([new WantedPage('gone', 'Gone', 1), new WantedPage('missing', 'missing', 1)], $this->store()->wanted('w', $all, 10, 0));
        self::assertSame([self::P2], self::ids($this->store()->wantedSources('w', 10, 0)));

        $this->store()->replaceLinks('01JKP00000000000000000000E', [new Link('01JKP00000000000000000000E', 'w', 'nowhere', 'Nowhere')]);
        $this->store()->replaceLinks(self::P4, [new Link(self::P4, 'w', 'nowhere', 'Nowhere')]);
        $this->refresh();
        self::assertSame([self::P2, self::P4, '01JKP00000000000000000000E'], self::ids($this->store()->wantedSources('w', 10, 0)));
    }

    public function testRedirects(): void
    {
        $this->page(self::P1, 'Page');
        $this->page(self::P2, 'Other');
        $this->store()->saveRedirect(new Redirect('w', 'b-old', self::P1));
        $this->store()->saveRedirect(new Redirect('w', 'a-old', self::P1));
        $this->store()->saveRedirect(new Redirect('w', 'c-old', self::P2));
        $this->refresh();

        self::assertSame(self::P1, $this->store()->redirect('w', 'a-old')?->pageId());
        self::assertNull($this->store()->redirect('other', 'a-old'));
        self::assertSame(['a-old', 'b-old'], array_map(static fn (Redirect $redirect): string => $redirect->slug(), $this->store()->redirectsTo(self::P1)));

        $redirect = $this->store()->redirect('w', 'a-old');
        self::assertNotNull($redirect);
        $this->store()->removeRedirect($redirect);
        $this->refresh();
        self::assertNull($this->store()->redirect('w', 'a-old'));
    }

    public function testCategories(): void
    {
        $this->page(self::P1, 'Beta');
        $this->page(self::P2, 'Alpha');
        $this->store()->replaceCategories(self::P1, [new Category(self::P1, 'w', 'Course'), new Category(self::P1, 'w', 'Basics')]);
        $this->store()->replaceCategories(self::P2, [new Category(self::P2, 'w', 'COURSE')]);
        $this->refresh();

        self::assertSame(['basics', 'course'], array_map(static fn (Category $category): string => $category->key(), $this->store()->categoriesOf(self::P1)));
        self::assertSame([self::P2, self::P1], self::ids($this->store()->inCategory('w', 'course', 10, 0)));
        self::assertSame([self::P1], self::ids($this->store()->inCategory('w', 'course', 1, 1)));
        self::assertSame([], $this->store()->inCategory('other', 'course', 10, 0));

        $this->store()->replaceCategories(self::P1, [new Category(self::P1, 'w', 'course')]);
        $this->refresh();
        self::assertSame(['course'], array_map(static fn (Category $category): string => $category->name(), $this->store()->categoriesOf(self::P1)));
    }

    public function testRemovingAPageRemovesWhatIsHis(): void
    {
        $page = $this->page(self::P1, 'Page');
        $this->page(self::P2, 'Other');
        $this->revision(self::P1, 1);
        $this->revision(self::P2, 1);
        $this->store()->replaceLinks(self::P1, [new Link(self::P1, 'w', 'other', 'Other')]);
        $this->store()->replaceLinks(self::P2, [new Link(self::P2, 'w', 'page', 'Page')]);
        $this->store()->replaceCategories(self::P1, [new Category(self::P1, 'w', 'C')]);
        $this->store()->saveRedirect(new Redirect('w', 'old', self::P1));
        $this->store()->saveRedirect(new Redirect('w', 'older', self::P2));

        $this->store()->remove($page);
        $this->refresh();

        self::assertNull($this->store()->find(self::P1));
        self::assertNull($this->store()->revision(self::P1, 1));
        self::assertSame([], $this->store()->linksFrom(self::P1));
        self::assertSame([], $this->store()->categoriesOf(self::P1));
        self::assertNull($this->store()->redirect('w', 'old'));
        self::assertNotNull($this->store()->redirect('w', 'older'));
        self::assertNotNull($this->store()->revision(self::P2, 1));
        self::assertCount(1, $this->store()->linksFrom(self::P2));
    }

    public function testATransactionReturnsWhatItsWorkReturns(): void
    {
        self::assertSame('done', $this->store()->transactional(fn (): string => self::P1 === $this->page(self::P1, 'Page')->id() ? 'done' : 'no'));
        $this->refresh();
        self::assertNotNull($this->store()->find(self::P1));
    }

    public function testTheServicesOverTheStore(): void
    {
        $world = new World(repository: $this->store());
        $page = $world->pages->create(World::WIKI, 'alice', 'Page', World::doc('[[Other]] text'), categories: ['C']);
        $world->pages->edit($page->id(), 'bob', World::doc('[[Third]] text'), 1);
        $world->pages->rename($page->id(), 'mod', 'Renamed');

        $child = $world->pages->create(World::WIKI, 'alice', 'Child', World::doc('[[Renamed]]'), $page->id());
        $world->pages->delete($page->id(), 'mod');
        $this->refresh();

        $child = $this->store()->find($child->id());
        self::assertNotNull($child);
        self::assertSame([null, 0], [$child->parentId(), $child->depth()]);
        self::assertNull($this->store()->find($page->id()));
        self::assertSame([], $this->store()->existingSlugs(World::WIKI, ['page', 'renamed']));
    }
}
