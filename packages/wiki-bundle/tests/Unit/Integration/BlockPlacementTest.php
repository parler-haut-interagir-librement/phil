<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Integration;

use Phil\Ujo\Block;
use Phil\Ujo\Document;
use Phil\WikiBundle\Domain\Exception\InvalidWiki;
use Phil\WikiBundle\Integration\EditLock\BlockPlacement;
use Phil\WikiBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BlockPlacement::class)]
final class BlockPlacementTest extends TestCase
{
    use AssertsThrown;

    private static function document(): Document
    {
        return new Document([
            new Block('a', 'paragraph', ['text' => 'A']),
            new Block('t', 'toggle', ['text' => 'T', 'open' => true, 'blocks' => [
                new Block('n1', 'paragraph', ['text' => 'N1']),
                new Block('n2', 'paragraph', ['text' => 'N2']),
            ]], ['anchor' => ['anchor' => 'x']]),
            new Block('b', 'paragraph', ['text' => 'B']),
        ], 5, '2.31');
    }

    /**
     * @return list<string>
     */
    private function ids(Document $document): array
    {
        return array_map(static fn (Block $block): string => $block->id, iterator_to_array($document->walk(), false));
    }

    public function testReplacingABlockWhereverItIs(): void
    {
        $document = BlockPlacement::put(self::document(), new Block('n2', 'paragraph', ['text' => 'Changed']), 'root', null);

        self::assertSame(['a', 't', 'n1', 'n2', 'b'], $this->ids($document));
        self::assertSame('Changed', $document->find('n2')?->data['text']);
        self::assertSame(['anchor' => ['anchor' => 'x']], $document->find('t')?->tunes);
        self::assertSame([5, '2.31'], [$document->time, $document->version]);

        $document = BlockPlacement::put(self::document(), new Block('a', 'paragraph', ['text' => 'A2']), 'root', 'b');
        self::assertSame(['a', 't', 'n1', 'n2', 'b'], $this->ids($document));
        self::assertSame('A2', $document->blocks[0]->data['text']);
    }

    public function testInsertingANewBlock(): void
    {
        self::assertSame(['new', 'a', 't', 'n1', 'n2', 'b'], $this->ids(BlockPlacement::put(self::document(), new Block('new', 'paragraph', ['text' => 'x']), 'root', null)));
        self::assertSame(['a', 'new', 't', 'n1', 'n2', 'b'], $this->ids(BlockPlacement::put(self::document(), new Block('new', 'paragraph', ['text' => 'x']), 'root', 'a')));
        self::assertSame(['a', 't', 'n1', 'n2', 'b', 'new'], $this->ids(BlockPlacement::put(self::document(), new Block('new', 'paragraph', ['text' => 'x']), 'root', 'b')));
        self::assertSame(['a', 't', 'n1', 'new', 'n2', 'b'], $this->ids(BlockPlacement::put(self::document(), new Block('new', 'paragraph', ['text' => 'x']), 't', 'n1')));
        self::assertSame(['a', 't', 'n1', 'n2', 'new', 'b'], $this->ids(BlockPlacement::put(self::document(), new Block('new', 'paragraph', ['text' => 'x']), 't', 'n2')));
    }

    public function testANewBlockComesOnlyAfterTheFirstBlockOfThatIdentifier(): void
    {
        $document = new Document([new Block('d', 'paragraph', ['text' => '1']), new Block('d', 'paragraph', ['text' => '2'])]);

        self::assertSame(['d', 'new', 'd'], $this->ids(BlockPlacement::put($document, new Block('new', 'paragraph', ['text' => 'x']), 'root', 'd')));
    }

    public function testWhereANewBlockCannotGo(): void
    {
        self::assertThrown(InvalidWiki::class, 'The block "zz" a new block comes after is not in the page.', static fn (): Document => BlockPlacement::put(self::document(), new Block('new', 'paragraph'), 'root', 'zz'));

        foreach (['zz', 'a', 'a:0', 't:0', 'c', 'c:2', 'c:x', ':0', 't:0:0', 'c:0:0'] as $list) {
            self::assertThrown(InvalidWiki::class, \sprintf('The page has no list "%s" to put a new block in.', $list), static fn (): Document => BlockPlacement::put(self::withColumns(), new Block('new', 'paragraph'), $list, null));
        }
    }

    public function testANewBlockGoesFirstInTheListOfAToggleOrOfAColumn(): void
    {
        $new = new Block('new', 'paragraph', ['text' => 'x']);

        $toggle = BlockPlacement::put(self::withColumns(), $new, 't', null)->find('t');
        self::assertSame(['new', 'n1', 'n2'], $this->ids(new Document($toggle?->children() ?? [])));
        self::assertSame(['T', true], [$toggle?->data['text'], $toggle?->data['open']]);
        self::assertSame(['anchor' => ['anchor' => 'x']], $toggle?->tunes);

        self::assertSame(['a', 't', 'n1', 'n2', 'b', 'c', 'new', 'c1', 'e'], $this->ids(BlockPlacement::put(self::withColumns(), $new, 'c:0', null)));

        $columns = BlockPlacement::put(self::withColumns(), $new, 'c:1', null)->find('c')?->data['cols'];
        self::assertEquals([['blocks' => [new Block('c1', 'paragraph', ['text' => 'C1'])]], ['width' => 2, 'blocks' => [$new]]], $columns);

        self::assertSame(['a', 't', 'n1', 'n2', 'b', 'c', 'c1', 'e', 'new'], $this->ids(BlockPlacement::put(self::withColumns(), $new, 'e', null)));
    }

    /**
     * The document, then two columns, the second without a list yet, and an empty toggle.
     */
    private static function withColumns(): Document
    {
        return new Document([
            ...self::document()->blocks,
            new Block('c', 'columns', ['cols' => [['blocks' => [new Block('c1', 'paragraph', ['text' => 'C1'])]], ['width' => 2]]]),
            new Block('e', 'toggle', ['text' => 'E', 'open' => true, 'blocks' => []]),
        ]);
    }

    public function testRemovingABlockWhereverItIs(): void
    {
        self::assertSame(['a', 't', 'n2', 'b'], $this->ids(BlockPlacement::remove(self::document(), 'n1')));
        self::assertSame(['t', 'n1', 'n2', 'b'], $this->ids(BlockPlacement::remove(self::document(), 'a')));
        self::assertSame(['a', 'b'], $this->ids(BlockPlacement::remove(self::document(), 't')));
        self::assertSame(['a', 't', 'n1', 'n2', 'b'], $this->ids(BlockPlacement::remove(self::document(), 'zz')));
        $blocks = BlockPlacement::remove(self::document(), 'n1')->find('t')?->data['blocks'];
        self::assertIsArray($blocks);
        self::assertSame([0], array_keys($blocks));
    }

    public function testAMapHoldingABlockKeepsItsKeys(): void
    {
        $document = new Document([new Block('w', 'wrapper', ['inner' => new Block('i', 'paragraph', ['text' => 'x']), 'n' => 1])]);

        self::assertSame(['inner', 'n'], array_keys(BlockPlacement::remove($document, 'i')->blocks[0]->data));
        self::assertSame(['inner', 'n'], array_keys(BlockPlacement::put($document, new Block('new', 'paragraph'), 'root', 'i')->blocks[0]->data));
    }
}
