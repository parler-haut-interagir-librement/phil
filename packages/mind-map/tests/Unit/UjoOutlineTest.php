<?php

declare(strict_types=1);

namespace Phil\MindMap\Tests\Unit;

use Phil\MindMap\Exception\InvalidMindMap;
use Phil\MindMap\Format\Draft;
use Phil\MindMap\Format\MindMapJson;
use Phil\MindMap\Format\TopicBudget;
use Phil\MindMap\Format\UjoOutline;
use Phil\MindMap\MindMap;
use Phil\MindMap\Topic;
use Phil\Ujo\Block;
use Phil\Ujo\Document;
use Phil\Ujo\Ujo;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

#[CoversClass(UjoOutline::class)]
#[CoversClass(Draft::class)]
#[CoversClass(TopicBudget::class)]
final class UjoOutlineTest extends TestCase
{
    public function testAMapIsOneListBlockRenderedAsANestedList(): void
    {
        $map = new MindMap(new Topic('plot', 'The plot & <more>', [
            new Topic('act1', 'Act "1"', [new Topic('heist', 'The heist')], true),
            new Topic('act2', 'Act 2'),
        ]));

        $document = UjoOutline::toDocument($map);
        $ujo = new Ujo();

        self::assertSame(
            '{"blocks":[{"id":"plot","type":"list","data":{"style":"unordered","meta":{},"items":[{"content":"The plot &amp; &lt;more&gt;","meta":{},"items":[{"content":"Act &quot;1&quot;","meta":{},"items":[{"content":"The heist","meta":{},"items":[]}]},{"content":"Act 2","meta":{},"items":[]}]}]}}]}',
            $ujo->encode($document),
        );
        self::assertSame(
            '<ul class="ujo-list ujo-list--unordered"><li>The plot &amp; &lt;more&gt;<ul><li>Act &quot;1&quot;<ul><li>The heist</li></ul></li><li>Act 2</li></ul></li></ul>',
            $ujo->toHtml($ujo->encode($document)),
        );
    }

    public function testAMapReadKeepsItsTextsWithFreshIdsAndNoFold(): void
    {
        $map = MindMapTest::plot()->withFolded('act1', true);
        $ujo = new Ujo();
        $document = $ujo->decode($ujo->encode(UjoOutline::toDocument($map)));

        $read = UjoOutline::fromDocument($document, new Randomizer(new Mt19937(1)));

        self::assertSame(['The plot', 'Act 1', 'The heist', 'The escape', 'Act 2'], $this->texts($read));
        self::assertFalse($read->root->children[0]->folded);
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/D', $read->root->id);
        self::assertSame(MindMapJson::encode($read), MindMapJson::encode(UjoOutline::fromDocument($document, new Randomizer(new Mt19937(1)))));
    }

    public function testInlineMarkupIsReadAsPlainText(): void
    {
        $document = new Document([new Block('l', 'list', ['style' => 'ordered', 'items' => [
            ['content' => '<b>Bold</b> &amp; <i>more</i><br>on two&nbsp;lines<BR/>here &apos;q&apos; &quot;', 'items' => [['content' => 'Child', 'meta' => ['checked' => true]]]],
        ]])]);

        self::assertSame(['Bold & more on two lines here \'q\' "', 'Child'], $this->texts(UjoOutline::fromDocument($document)));
    }

    public function testAHeaderBeforeTheListNamesTheRootOfSeveralItems(): void
    {
        $document = new Document([
            new Block('p', 'paragraph', ['text' => 'Intro']),
            new Block('h', 'header', ['text' => 'Ideas', 'level' => 2]),
            new Block('h2', 'header', ['text' => 'Not this one', 'level' => 3]),
            new Block('l', 'list', ['style' => 'unordered', 'items' => [['content' => 'One'], ['content' => 'Two']]]),
            new Block('l2', 'list', ['style' => 'unordered', 'items' => [['content' => 'Not read']]]),
        ]);

        self::assertSame(['Ideas', 'One', 'Two'], $this->texts(UjoOutline::fromDocument($document)));
    }

    public function testOneTopItemIsTheRootWhateverTheHeader(): void
    {
        $document = new Document([
            new Block('h', 'header', ['text' => 'Ideas', 'level' => 2]),
            new Block('l', 'list', ['style' => 'unordered', 'items' => [['content' => 'One']]]),
        ]);

        self::assertSame(['One'], $this->texts(UjoOutline::fromDocument($document)));
    }

    public function testAHeaderAloneIsAMapOfOneTopic(): void
    {
        $document = new Document([new Block('h', 'header', ['text' => 'Alone', 'level' => 1])]);

        self::assertSame(['Alone'], $this->texts(UjoOutline::fromDocument($document)));
    }

    /**
     * @return iterable<string, array{Document, string}>
     */
    public static function invalidDocuments(): iterable
    {
        yield 'empty' => [new Document(), 'The mind map is invalid: an outline holds a topic at least.'];
        yield 'items that are no list' => [new Document([new Block('l', 'list', ['items' => 'One'])]), 'The mind map is invalid at blocks[0].items: the items of a list are a list.'];
        yield 'no items' => [new Document([new Block('p', 'paragraph', []), new Block('l', 'list', [])]), 'The mind map is invalid at blocks[1].items: the items of a list are a list.'];
        yield 'an item that is no object' => [new Document([new Block('l', 'list', ['items' => [['content' => 'A', 'items' => ['B']]]])]), 'The mind map is invalid at blocks[0].items[0].items[0]: a topic has a text.'];
        yield 'nested items that are no list' => [new Document([new Block('l', 'list', ['items' => [['content' => 'A', 'items' => 'B']]])]), 'The mind map is invalid at blocks[0].items[0].items: the items of a list are a list.'];
        yield 'an item without content' => [new Document([new Block('l', 'list', ['items' => [['content' => 'A', 'items' => [['content' => 3]]]]])]), 'The mind map is invalid at blocks[0].items[0].items[0]: a topic has a text.'];
        yield 'two items and a header without text' => [new Document([new Block('h', 'header', ['level' => 1]), new Block('l', 'list', ['items' => [['content' => 'A'], ['content' => 'B']]])]), 'The mind map is invalid at title: a topic has a text.'];
    }

    #[DataProvider('invalidDocuments')]
    public function testAnInvalidDocumentIsRefused(Document $document, string $message): void
    {
        try {
            UjoOutline::fromDocument($document);
            self::fail('It was read.');
        } catch (InvalidMindMap $invalidMindMap) {
            self::assertSame($message, $invalidMindMap->getMessage());
        }
    }

    public function testAListOfTenThousandTopicsIsReadAndOneMoreRefused(): void
    {
        $items = array_fill(0, 9999, ['content' => 'Topic']);
        self::assertSame(10000, UjoOutline::fromDocument(new Document([new Block('l', 'list', ['items' => [['content' => 'Root', 'items' => $items]]])]))->count());

        $this->expectExceptionObject(InvalidMindMap::because('a mind map holds at most 10000 topics'));
        UjoOutline::fromDocument(new Document([new Block('l', 'list', ['items' => [['content' => 'Root', 'items' => [...$items, ['content' => 'One more']]]]])]));
    }

    public function testAnErrorNamesTheItemByItsPlaceNotItsKey(): void
    {
        $document = new Document([new Block('l', 'list', ['items' => [['content' => 'Root', 'items' => ['x' => ['content' => 'A'], 7 => ['content' => 3]]]]])]);

        try {
            UjoOutline::fromDocument($document);
            self::fail('It was read.');
        } catch (InvalidMindMap $invalidMindMap) {
            self::assertSame('blocks[0].items[0].items[1]', $invalidMindMap->path);
        }
    }

    public function testItemsKeyedByNameAreReadInOrder(): void
    {
        $document = new Document([new Block('l', 'list', ['items' => ['a' => ['content' => 'Root', 'items' => ['x' => ['content' => 'Child']]]]])]);

        self::assertSame(['Root', 'Child'], $this->texts(UjoOutline::fromDocument($document)));
    }

    /**
     * @return list<string>
     */
    private function texts(MindMap $map): array
    {
        return array_map(static fn (Topic $topic): string => $topic->text, $map->topics());
    }
}
