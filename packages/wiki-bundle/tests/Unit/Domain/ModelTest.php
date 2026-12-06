<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\WikiBundle\Domain\Exception\InvalidWiki;
use Phil\WikiBundle\Domain\Model\Category;
use Phil\WikiBundle\Domain\Model\Link;
use Phil\WikiBundle\Domain\Model\Page;
use Phil\WikiBundle\Domain\Model\Redirect;
use Phil\WikiBundle\Domain\Model\Revision;
use Phil\WikiBundle\Domain\ValueObject\WantedPage;
use Phil\WikiBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Page::class)]
#[CoversClass(Revision::class)]
#[CoversClass(Link::class)]
#[CoversClass(Redirect::class)]
#[CoversClass(Category::class)]
#[CoversClass(WantedPage::class)]
final class ModelTest extends TestCase
{
    use AssertsThrown;

    private const string P1 = '01JKP00000000000000000000A';

    private const string P2 = '01JKP00000000000000000000B';

    private const string R1 = '01JKR00000000000000000000A';

    public function testAPage(): void
    {
        $at = new DateTimeImmutable('2026-12-02 10:00 UTC');
        $page = new Page(self::P1, 'course-1', ' Économie ', $at);

        self::assertSame(self::P1, $page->id());
        self::assertSame('course-1', $page->wiki());
        self::assertSame('Économie', $page->title());
        self::assertSame('economie', $page->slug());
        self::assertNull($page->parentId());
        self::assertSame(0, $page->depth());
        self::assertSame(0, $page->position());
        self::assertFalse($page->isProtected());
        self::assertSame(0, $page->latestRevision());
        self::assertSame($at, $page->createdAt());
        self::assertSame($at, $page->updatedAt());

        $later = $at->modify('+1 hour');
        $page->rename('Macro-économie', $later);
        $page->place(self::P2, 2, 3);
        $page->protect(true);
        $page->revised(4, $later);
        $page->revised(2, $later->modify('+1 hour'));

        self::assertSame('Macro-économie', $page->title());
        self::assertSame('macro-economie', $page->slug());
        self::assertSame(self::P2, $page->parentId());
        self::assertSame(2, $page->depth());
        self::assertSame(3, $page->position());
        self::assertTrue($page->isProtected());
        self::assertSame(4, $page->latestRevision());
        self::assertEquals($later->modify('+1 hour'), $page->updatedAt());
        self::assertSame($at, $page->createdAt());

        $page->rank(7);
        self::assertSame(7, $page->position());
        $page->rank(-1);
        self::assertSame(0, $page->position());
        $page->place(null, -3, -2);
        self::assertNull($page->parentId());
        self::assertSame(0, $page->depth());
        self::assertSame(0, $page->position());
        $page->protect(false);
        self::assertFalse($page->isProtected());
        self::assertThrown(InvalidWiki::class, 'The page identifier', static fn () => $page->place('nope', 1, 1));
    }

    public function testARevision(): void
    {
        $at = new DateTimeImmutable('2026-12-02 10:00 UTC');
        $revision = new Revision(self::R1, self::P1, 2, 'alice', 'Title', '{"blocks":[]}', ' First ', $at, 1);

        self::assertSame(self::R1, $revision->id());
        self::assertSame(self::P1, $revision->pageId());
        self::assertSame(2, $revision->number());
        self::assertSame('alice', $revision->author());
        self::assertSame('Title', $revision->title());
        self::assertSame('{"blocks":[]}', $revision->content());
        self::assertSame(13, $revision->size());
        self::assertSame('First', $revision->summary());
        self::assertSame(1, $revision->restoredFrom());
        self::assertSame($at, $revision->createdAt());
        self::assertSame($at, $revision->savedAt());

        $later = $at->modify('+1 minute');
        $revision->amend('{"blocks":[1]}', $later);
        $revision->reassign('ghost');

        self::assertSame('{"blocks":[1]}', $revision->content());
        self::assertSame($later, $revision->savedAt());
        self::assertSame($at, $revision->createdAt());
        self::assertSame('ghost', $revision->author());
        self::assertNull(new Revision(self::R1, self::P1, 1, 'alice', 'Title', 'x', '', $at)->restoredFrom());
        self::assertSame(1_048_576, new Revision(self::R1, self::P1, 1, 'alice', 'Title', str_repeat('x', 1_048_576), '', $at)->size());
    }

    public function testABadRevision(): void
    {
        $at = new DateTimeImmutable('2026-12-02 10:00 UTC');

        foreach ([[0, null], [2, 0], [2, 2], [2, 3]] as [$number, $restoredFrom]) {
            self::assertThrown(InvalidWiki::class, 'A revision is numbered from 1, and is restored from an earlier one.', static fn (): Revision => new Revision(self::R1, self::P1, $number, 'alice', 'Title', 'x', '', $at, $restoredFrom));
        }

        foreach (['', str_repeat('x', 1_048_577)] as $content) {
            self::assertThrown(InvalidWiki::class, 'The content of a revision is 1 to 1048576 bytes', static fn (): Revision => new Revision(self::R1, self::P1, 1, 'alice', 'Title', $content, '', $at));
        }

        $revision = new Revision(self::R1, self::P1, 1, 'alice', 'Title', 'x', '', $at);
        self::assertThrown(InvalidWiki::class, 'The content of a revision', static fn () => $revision->amend('', $at));
    }

    public function testALinkARedirectAndACategory(): void
    {
        $link = new Link(self::P1, 'course-1', 'algebra', 'Algebra');
        self::assertSame([self::P1, 'course-1', 'algebra', 'Algebra'], [$link->pageId(), $link->wiki(), $link->targetSlug(), $link->targetTitle()]);

        $redirect = new Redirect('course-1', 'old-title', self::P1);
        self::assertSame(['course-1', 'old-title', self::P1], [$redirect->wiki(), $redirect->slug(), $redirect->pageId()]);

        $category = new Category(self::P1, 'course-1', ' Algèbre LINÉAIRE ');
        self::assertSame([self::P1, 'course-1', 'Algèbre LINÉAIRE', 'algèbre linéaire'], [$category->pageId(), $category->wiki(), $category->name(), $category->key()]);
        self::assertSame('algèbre', Category::keyOf(' ALGÈBRE '));

        $wanted = new WantedPage('proofs', 'Proofs', 3);
        self::assertSame(['proofs', 'Proofs', 3], [$wanted->slug, $wanted->title, $wanted->links]);
    }
}
