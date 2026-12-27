<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Tests\Unit;

use Phil\ContentArchive\ContentModel;
use Phil\ContentArchive\ContentModels;
use Phil\ContentArchive\ContentTree;
use Phil\ContentArchive\Tests\Unit\Fixture\Samples;
use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\ItemRef;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ContentTree::class)]
final class ContentTreeTest extends TestCase
{
    /**
     * @param array<string, mixed>        $parents  by the key of the item
     * @param list<string>                $roots
     * @param array<string, list<string>> $children
     * @param list<string>                $cyclic
     */
    #[DataProvider('trees')]
    public function testEachItemIsUnderItsParent(array $parents, array $roots, array $children, array $cyclic): void
    {
        $items = [];

        foreach ($parents as $key => $parent) {
            $items[] = new Item(Samples::ref($key), null === $parent ? [] : ['parent' => $parent]);
        }

        $tree = ContentTree::of(Samples::package($items), new ContentModels(new ContentModel('page', parent: 'parent')));
        $keys = static fn (array $refs): array => array_map(static fn (ItemRef $ref): string => $ref->key(), $refs);
        $found = [];

        foreach ($items as $item) {
            $found[$item->ref->key()] = $keys($tree->childrenOf($item->ref));
        }

        self::assertSame($roots, $keys($tree->roots));
        self::assertSame($children, array_filter($found));
        self::assertSame($cyclic, array_keys($tree->cyclic));
        self::assertSame($cyclic, array_values($keys($tree->cyclic)));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, list<string>, array<string, list<string>>, list<string>}>
     */
    public static function trees(): iterable
    {
        yield 'by key, by identifier and by number' => [['page:1' => null, 'page:2' => 'page:1', 'page:3' => '1', 'page:4' => 2], ['page:1'], ['page:1' => ['page:2', 'page:3'], 'page:2' => ['page:4']], []];
        yield 'under another kind' => [['folder:a' => null, 'page:1' => 'folder:a'], ['folder:a'], ['folder:a' => ['page:1']], []];
        yield 'an identifier with a colon' => [['page:a:b' => null, 'page:1' => 'a:b', 'page:2' => 'page:a:b'], ['page:a:b'], ['page:a:b' => ['page:1', 'page:2']], []];
        yield 'an identifier that reads as a key' => [['page:page:1' => null, 'page:1' => null, 'page:2' => 'page:1'], ['page:page:1', 'page:1'], ['page:1' => ['page:2']], []];
        yield 'two cycles' => [['page:1' => '2', 'page:2' => '1', 'page:3' => '4', 'page:4' => '3'], ['page:1', 'page:2', 'page:3', 'page:4'], [], ['page:1', 'page:2', 'page:3', 'page:4']];
        yield 'an absent parent' => [['page:1' => '9', 'page:2' => ''], ['page:1', 'page:2'], [], []];
        yield 'a parent that is no key' => [['page:1' => "a\u{0}b", 'page:2' => ' ', 'page:3' => str_repeat('é', 96), 'page:4' => ['1'], 'page:5' => "\xC2\xA0", 'page:6' => 'folder: '], ['page:1', 'page:2', 'page:3', 'page:4', 'page:5', 'page:6'], [], []];
        yield 'the longest identifier' => [['page:'.str_repeat('é', 95).'a' => null, 'page:1' => str_repeat('é', 95).'a'], ['page:'.str_repeat('é', 95).'a'], ['page:'.str_repeat('é', 95).'a' => ['page:1']], []];
        yield 'a cycle of one' => [['page:1' => '1', 'page:2' => '1'], ['page:1'], ['page:1' => ['page:2']], ['page:1']];
        yield 'a cycle of two' => [['page:1' => '2', 'page:2' => '1'], ['page:1', 'page:2'], [], ['page:1', 'page:2']];
        yield 'a cycle of three and a branch that leads to it' => [['page:5' => '4', 'page:4' => '3', 'page:1' => '2', 'page:2' => '3', 'page:3' => '1', 'page:6' => '5'], ['page:1', 'page:2', 'page:3'], ['page:5' => ['page:6'], 'page:4' => ['page:5'], 'page:3' => ['page:4']], ['page:1', 'page:2', 'page:3']];
    }

    public function testAKindWithoutParentIsAtTheTop(): void
    {
        $tree = ContentTree::of(Samples::package([new Item(Samples::ref('note:1'), ['parent' => '2']), new Item(Samples::ref('note:2'))]), new ContentModels());

        self::assertCount(2, $tree->roots);
    }

    public function testTenThousandItemsInALine(): void
    {
        $items = [];

        for ($id = 1; $id <= 10_000; ++$id) {
            $items[] = new Item(Samples::ref('page:'.$id), ['parent' => (string) ($id - 1)]);
        }

        $tree = ContentTree::of(Samples::package($items), new ContentModels(new ContentModel('page', parent: 'parent')));

        self::assertCount(1, $tree->roots);
        self::assertSame([], $tree->cyclic);
        self::assertSame('page:10000', $tree->childrenOf(Samples::ref('page:9999'))[0]->key());
    }
}
