<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Application\Linking;

use Phil\Ujo\Block;
use Phil\Ujo\Document;
use Phil\WikiBundle\Application\Linking\LinkProposal;
use Phil\WikiBundle\Application\Linking\TitleLinker;
use Phil\WikiBundle\Domain\Exception\ActionNotAllowed;
use Phil\WikiBundle\Domain\Model\Link;
use Phil\WikiBundle\Domain\Model\Revision;
use Phil\WikiBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\WikiBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TitleLinker::class)]
#[CoversClass(LinkProposal::class)]
final class TitleLinkerTest extends TestCase
{
    use AssertsThrown;

    private World $world;

    private string $pageId;

    protected function setUp(): void
    {
        $this->world = new World();
        $this->world->pages->create(World::WIKI, 'alice', 'Algebra', World::doc('x'));
        $this->world->pages->create(World::WIKI, 'alice', 'Geometry', World::doc('x'));
        $this->world->pages->create(World::WIKI, 'alice', 'Calculus', World::doc('x'));
        $this->world->pages->create(World::WIKI, 'alice', 'Topology', World::doc('x'));

        $this->pageId = $this->world->pages->create(World::WIKI, 'alice', 'Mathematics', new Document([
            new Block('h', 'header', ['text' => 'Algebra and Mathematics', 'level' => 2]),
            new Block('p', 'paragraph', ['text' => 'Mathematics holds algebra, then Algebra again, and <a href="/x">Geometry</a>, and [[Calculus]].']),
            new Block('t', 'toggle', ['text' => 'More geometry', 'open' => false, 'blocks' => [
                new Block('n', 'paragraph', ['text' => 'Topology and geometry.']),
            ]]),
        ]))->id();
    }

    public function testTheProposals(): void
    {
        self::assertEquals([
            new LinkProposal('p', 'algebra', 'Algebra', 'algebra'),
            new LinkProposal('t', 'geometry', 'Geometry', 'geometry'),
            new LinkProposal('n', 'topology', 'Topology', 'Topology'),
        ], $this->world->linker->propose($this->pageId));
    }

    public function testApplyingEveryProposal(): void
    {
        $revision = $this->world->linker->apply($this->pageId, 'bob');
        $texts = $this->world->content->texts($this->world->content->decode($revision->content()));

        self::assertSame(2, $revision->number());
        self::assertSame(TitleLinker::SUMMARY, $revision->summary());
        self::assertSame('Algebra and Mathematics', $texts[0]);
        self::assertSame('Mathematics holds [[algebra]], then Algebra again, and <a href="/x">Geometry</a>, and [[Calculus]].', $texts[1]);
        self::assertSame('More [[geometry]]', $texts[2]);
        self::assertSame('[[Topology]] and geometry.', $texts[3]);
        self::assertSame([], $this->world->linker->propose($this->pageId));
        self::assertSame(['algebra', 'calculus', 'geometry', 'topology'], array_map(static fn (Link $link): string => $link->targetSlug(), $this->world->repository->linksFrom($this->pageId)));
    }

    public function testApplyingTheChosenOnes(): void
    {
        $revision = $this->world->linker->apply($this->pageId, 'bob', ['topology'], 'Linked one');
        $texts = $this->world->content->texts($this->world->content->decode($revision->content()));

        self::assertSame('Linked one', $revision->summary());
        self::assertStringNotContainsString('[[algebra]]', $texts[1]);
        self::assertSame('[[Topology]] and geometry.', $texts[3]);
    }

    public function testNothingToLinkKeepsTheRevision(): void
    {
        self::assertSame(1, $this->world->linker->apply($this->pageId, 'bob', [])->number());
    }

    public function testAPageTheReaderMayNotReadIsNeverProposed(): void
    {
        $this->world->policy->hidden = ['algebra'];

        self::assertEquals([
            new LinkProposal('t', 'geometry', 'Geometry', 'geometry'),
            new LinkProposal('n', 'topology', 'Topology', 'Topology'),
        ], $this->world->linker->propose($this->pageId, 'alice'));
        self::assertCount(3, $this->world->linker->propose($this->pageId, 'mod'));
    }

    public function testAPageTheMemberMayNotReadIsNeverLinked(): void
    {
        $this->world->policy->hidden = ['topology'];
        $texts = $this->world->content->texts($this->world->content->decode($this->world->linker->apply($this->pageId, 'bob')->content()));

        self::assertSame('Topology and geometry.', $texts[3]);
        self::assertStringContainsString('[[algebra]]', $texts[1]);
    }

    public function testTheRights(): void
    {
        $this->world->policy->hidden = ['mathematics'];

        self::assertThrown(ActionNotAllowed::class, '"read"', fn (): array => $this->world->linker->propose($this->pageId, 'alice'));
        self::assertThrown(ActionNotAllowed::class, '"edit"', fn (): Revision => $this->world->linker->apply($this->pageId, 'alice'));
        self::assertCount(3, $this->world->linker->propose($this->pageId, 'mod'));
    }
}
