<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Integration;

use Phil\EditLockBundle\Application\BlockStore;
use Phil\EditLockBundle\Domain\ValueObject\Fence;
use Phil\EditLockBundle\Domain\ValueObject\Holder;
use Phil\EditLockBundle\Domain\ValueObject\LeaseKey;
use Phil\Ujo\Block;
use Phil\Ujo\Document;
use Phil\WikiBundle\Domain\Model\Link;
use Phil\WikiBundle\Integration\EditLock\WikiBlockStore;
use Phil\WikiBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WikiBlockStore::class)]
final class WikiBlockStoreTest extends TestCase
{
    public function testSavingAndRemovingTheBlocksOfAPage(): void
    {
        $world = new World();
        $page = $world->pages->create(World::WIKI, 'alice', 'Page', World::doc('One', 'Two'));
        $store = new WikiBlockStore($world->pages);
        $resource = $store->resource($page->id());
        $holder = Holder::of('alice', 'Alice');
        $fence = Fence::of(LeaseKey::of($resource, 'p1'), $holder, 1);

        self::assertSame('wiki-page:'.$page->id(), $resource);

        $store->save($resource, new Block('p1', 'paragraph', ['text' => 'One [[Link]]']), 'root', null, $holder, $fence);
        $store->save($resource, new Block('p3', 'paragraph', ['text' => 'Three']), 'root', 'p2', $holder, $fence);
        $store->remove($resource, 'p2', $holder, $fence);

        $revision = $world->repository->revision($page->id(), 1);
        self::assertNotNull($revision);
        self::assertSame(['One [[Link]]', 'Three'], $world->content->texts($world->content->decode($revision->content())));
        self::assertSame(1, $page->latestRevision());
        self::assertSame(['link'], array_map(static fn (Link $link): string => $link->targetSlug(), $world->repository->linksFrom($page->id())));

        $world->clock->modify('+1 hour');
        $store->save($resource, new Block('p3', 'paragraph', ['text' => 'Later']), 'root', null, Holder::of('bob', 'Bob'), $fence);
        self::assertSame(2, $page->latestRevision());
        self::assertSame('bob', $world->repository->revision($page->id(), 2)?->author());
    }

    public function testOtherResourcesGoToTheNextStore(): void
    {
        $world = new World();
        $holder = Holder::of('alice', 'Alice');
        $fence = Fence::of(LeaseKey::of('article:1'), $holder, 1);
        $block = new Block('x', 'paragraph', ['text' => 'x']);
        $next = $this->createMock(BlockStore::class);
        $next->expects(self::once())->method('save')->with('article:1', $block, 'root', 'y', $holder, $fence);
        $next->expects(self::once())->method('remove')->with('article:1', 'x', $holder, $fence);
        $next->expects(self::once())->method('descendants')->with('article:1', 'x')->willReturn(['y']);
        $store = new WikiBlockStore($world->pages, 'wiki:', $next);

        $store->save('article:1', $block, 'root', 'y', $holder, $fence);
        $store->remove('article:1', 'x', $holder, $fence);
        self::assertSame(['y'], $store->descendants('article:1', 'x'));

        self::assertSame('wiki:P', $store->resource('P'));
        $alone = new WikiBlockStore($world->pages);
        $alone->save('article:1', $block, 'root', null, $holder, $fence);
        $alone->remove('article:1', 'x', $holder, $fence);
        self::assertSame([], $alone->descendants('article:1', 'x'));
        self::assertSame([], $world->repository->recent(World::WIKI, 10, 0));
    }

    public function testTheBlocksNestedInABlockOfThePage(): void
    {
        $world = new World();
        $page = $world->pages->create(World::WIKI, 'alice', 'Page', Document::fromArray(['blocks' => [
            ['id' => 't1', 'type' => 'toggle', 'data' => ['text' => 'T', 'blocks' => [
                ['id' => 'c1', 'type' => 'columns', 'data' => ['cols' => [['blocks' => [['id' => 'c2', 'type' => 'paragraph', 'data' => ['text' => 'deep']]]]]]],
                ['id' => 'c3', 'type' => 'paragraph', 'data' => ['text' => 'x']],
            ]]],
            ['id' => 'p1', 'type' => 'paragraph', 'data' => ['text' => 'y']],
        ]]));
        $store = new WikiBlockStore($world->pages);
        $resource = $store->resource($page->id());

        self::assertSame(['c1', 'c2', 'c3'], $store->descendants($resource, 't1'));
        self::assertSame(['c2'], $store->descendants($resource, 'c1'));
        self::assertSame([], $store->descendants($resource, 'p1'));
        self::assertSame([], $store->descendants($resource, 'gone'));

        $store->save($resource, new Block('t1', 'toggle', ['text' => 'T', 'blocks' => []]), 'root', null, Holder::of('alice', 'Alice'), Fence::of(LeaseKey::of($resource, 't1'), Holder::of('alice', 'Alice'), 1));
        self::assertSame([], $store->descendants($resource, 't1'), 'The latest revision is read.');
    }
}
