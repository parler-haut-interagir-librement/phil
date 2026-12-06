<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Application;

use Phil\TextDiff\Ujo\BlockChange;
use Phil\TextDiff\Ujo\BlockChangeKind;
use Phil\Ujo\Block;
use Phil\Ujo\Document;
use Phil\WikiBundle\Application\Revisions;
use Phil\WikiBundle\Application\WikiMaintenance;
use Phil\WikiBundle\Domain\Exception\ActionNotAllowed;
use Phil\WikiBundle\Domain\Exception\InvalidWiki;
use Phil\WikiBundle\Domain\Exception\RevisionNotFound;
use Phil\WikiBundle\Domain\Model\Revision;
use Phil\WikiBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\WikiBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Revisions::class)]
#[CoversClass(WikiMaintenance::class)]
final class RevisionsTest extends TestCase
{
    use AssertsThrown;

    public function testTheHistoryNewestFirst(): void
    {
        $world = new World();
        $page = $world->pages->create(World::WIKI, 'alice', 'Page', World::doc('One'));
        $world->pages->edit($page->id(), 'bob', World::doc('Two'), 1);
        $world->pages->edit($page->id(), 'cy', World::doc('Three'), 2);

        self::assertSame([3, 2, 1], array_map(static fn (Revision $revision): int => $revision->number(), $world->revisions->history($page->id())));
        self::assertSame([2], array_map(static fn (Revision $revision): int => $revision->number(), $world->revisions->history($page->id(), limit: 1, offset: 1)));
        self::assertSame('bob', $world->revisions->revision($page->id(), 2)->author());
        self::assertThrown(RevisionNotFound::class, 'has no revision 4', static fn (): Revision => $world->revisions->revision($page->id(), 4));
        self::assertThrown(InvalidWiki::class, 'A listing', static fn (): array => $world->revisions->history($page->id(), limit: 0));

        $world->policy->hidden = ['page'];
        self::assertThrown(ActionNotAllowed::class, '"read"', static fn (): array => $world->revisions->history($page->id(), 'alice'));
        self::assertThrown(ActionNotAllowed::class, '"read"', static fn (): Revision => $world->revisions->revision($page->id(), 1, 'alice'));
    }

    public function testComparingTwoRevisions(): void
    {
        $world = new World();
        $page = $world->pages->create(World::WIKI, 'alice', 'Page', new Document([
            new Block('a', 'paragraph', ['text' => 'The quick fox']),
            new Block('b', 'paragraph', ['text' => 'Gone soon']),
        ]));
        $world->pages->edit($page->id(), 'bob', new Document([
            new Block('a', 'paragraph', ['text' => 'The slow fox']),
            new Block('c', 'paragraph', ['text' => 'New']),
        ]), 1);

        $diff = $world->revisions->compare($page->id(), 1, 2);
        $kinds = array_map(static fn (BlockChange $change): BlockChangeKind => $change->kind, $diff->topLevel());

        self::assertContains(BlockChangeKind::Changed, $kinds);
        self::assertContains(BlockChangeKind::Removed, $kinds);
        self::assertContains(BlockChangeKind::Added, $kinds);
        self::assertTrue($world->revisions->compare($page->id(), 2, 2)->isIdentical());

        $html = $world->revisions->compareHtml($page->id(), 1, 2);
        self::assertStringContainsString('<del>quick</del>', $html);
        self::assertStringContainsString('<ins>slow</ins>', $html);
    }

    public function testForgettingAMember(): void
    {
        $world = new World();
        $page = $world->pages->create(World::WIKI, 'alice', 'Page', World::doc('One'));
        $world->pages->edit($page->id(), 'bob', World::doc('Two'), 1);
        $world->pages->edit($page->id(), 'alice', World::doc('Three'), 2);

        self::assertSame(2, $world->maintenance->forgetMember('alice'));
        self::assertSame(['ghost', 'bob', 'ghost'], array_map(static fn (Revision $revision): string => $revision->author(), $world->revisions->history($page->id())));
        self::assertSame(0, $world->maintenance->forgetMember('alice'));
        self::assertThrown(InvalidWiki::class, 'A member', static fn (): int => $world->maintenance->forgetMember('a@b'));
        self::assertThrown(InvalidWiki::class, 'A member', static fn (): WikiMaintenance => new WikiMaintenance($world->repository, ''));
        self::assertSame('former-member', WikiMaintenance::STAND_IN);
    }
}
