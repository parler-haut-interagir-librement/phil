<?php

declare(strict_types=1);

namespace Phil\Ujo\Tests\Unit;

use Phil\Ujo\Block;
use Phil\Ujo\Document;
use Phil\Ujo\Exception\InvalidDocument;
use Phil\Ujo\Normalizer;
use Phil\Ujo\Schema\Html;
use Phil\Ujo\Schema\Property;
use Phil\Ujo\Schema\Shape;
use Phil\Ujo\Type\BlockType;
use Phil\Ujo\Type\BlockTypeRegistry;
use Phil\Ujo\Type\CommunityTypes;
use Phil\Ujo\Type\StandardTypes;
use Phil\Ujo\Ujo;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Normalizer::class)]
#[CoversClass(Ujo::class)]
#[CoversClass(Html::class)]
#[CoversClass(BlockType::class)]
#[CoversClass(StandardTypes::class)]
#[CoversClass(CommunityTypes::class)]
final class BlankTest extends UjoTestCase
{
    /**
     * @return iterable<string, array{string, array<array-key, mixed>}>
     */
    public static function blankBlocks(): iterable
    {
        yield 'paragraph' => ['paragraph', ['text' => '']];
        yield 'paragraph of white space and empty elements' => ['paragraph', ['text' => " &nbsp;\u{A0}\u{2003}<b> </b><br>\n"]];
        yield 'header' => ['header', ['text' => '<i></i>', 'level' => 3]];
        yield 'list' => ['list', ['style' => 'ordered', 'items' => [['content' => ' ', 'items' => [['content' => '<br>']]], ['content' => '']]]];
        yield 'quote' => ['quote', ['text' => '', 'caption' => ' ']];
        yield 'warning' => ['warning', []];
        yield 'code' => ['code', ['code' => " \n\t"]];
        yield 'table' => ['table', ['content' => [['', ' '], ['<br>', ['text' => '']]]]];
        yield 'table without rows' => ['table', []];
        yield 'alert' => ['alert', ['text' => '&nbsp;']];
        yield 'toggle' => ['toggle', ['text' => '', 'blocks' => [['id' => 'p', 'type' => 'paragraph', 'data' => ['text' => '']]]]];
        yield 'columns' => ['columns', ['cols' => [['blocks' => []], ['blocks' => [['id' => 'p', 'type' => 'paragraph', 'data' => ['text' => ' ']]]]]]];
    }

    /**
     * @param array<array-key, mixed> $data
     */
    #[DataProvider('blankBlocks')]
    public function testABlockShowingNothingIsBlank(string $type, array $data): void
    {
        self::assertTrue(self::normalizer()->isBlank(new Document([new Block('b', $type, $data)])));
    }

    /**
     * @return iterable<string, array{string, array<array-key, mixed>}>
     */
    public static function filledBlocks(): iterable
    {
        yield 'paragraph' => ['paragraph', ['text' => '<b>a</b>']];
        yield 'paragraph of a character reference' => ['paragraph', ['text' => '&amp;']];
        yield 'header' => ['header', ['text' => 'a']];
        yield 'list' => ['list', ['style' => 'unordered', 'items' => [['content' => ''], ['content' => 'b']]]];
        yield 'nested list item' => ['list', ['style' => 'unordered', 'items' => [['content' => '', 'items' => [['content' => 'c']]]]]];
        yield 'quote' => ['quote', ['text' => 'a']];
        yield 'quote caption' => ['quote', ['text' => '', 'caption' => 'b']];
        yield 'warning title' => ['warning', ['title' => 'a']];
        yield 'warning message' => ['warning', ['message' => 'b']];
        yield 'code' => ['code', ['code' => '0']];
        yield 'table cell' => ['table', ['content' => [['', 'a']]]];
        yield 'table rich cell' => ['table', ['content' => [['', ['text' => 'a']]]]];
        yield 'table caption' => ['table', ['caption' => 'c', 'content' => [['']]]];
        yield 'table later row' => ['table', ['content' => [[''], ['b']]]];
        yield 'alert' => ['alert', ['text' => 'a']];
        yield 'toggle' => ['toggle', ['text' => 'a']];
        yield 'toggle child' => ['toggle', ['text' => '', 'blocks' => [['id' => 'p', 'type' => 'paragraph', 'data' => ['text' => 'a']]]]];
        yield 'columns child' => ['columns', ['cols' => [['blocks' => []], ['blocks' => [['id' => 'd', 'type' => 'delimiter', 'data' => []]]]]]];
        yield 'delimiter' => ['delimiter', []];
        yield 'image' => ['image', ['file' => ['url' => 'https://example.com/a.png']]];
    }

    /**
     * @param array<array-key, mixed> $data
     */
    #[DataProvider('filledBlocks')]
    public function testABlockShowingSomethingIsNotBlank(string $type, array $data): void
    {
        self::assertFalse(self::normalizer()->isBlank(new Document([new Block('b', $type, $data)])));
    }

    public function testADocumentIsBlankWhenAllItsBlocksAre(): void
    {
        $ujo = new Ujo();
        $blank = '{"blocks":[{"id":"a","type":"paragraph","data":{"text":""}},{"id":"b","type":"header","data":{"text":" "}}]}';

        self::assertTrue($ujo->isBlank('{"blocks":[]}'));
        self::assertTrue($ujo->isBlank($blank));
        self::assertTrue($ujo->isBlank($ujo->decode($blank)));
        self::assertFalse($ujo->isBlank('{"blocks":[{"id":"a","type":"paragraph","data":{"text":""}},{"id":"b","type":"paragraph","data":{"text":"b"}}]}'));
    }

    public function testATypeThatDoesNotSayWhenItIsBlankNeverIs(): void
    {
        $normalizer = new Normalizer(new BlockTypeRegistry(new BlockType('note', new Shape(['text' => Property::required(new Html())]))));

        self::assertFalse($normalizer->isBlank(new Document([new Block('n', 'note', ['text' => ''])])));
    }

    public function testADocumentIsCheckedBeforeItIsFoundBlank(): void
    {
        $this->expectException(InvalidDocument::class);

        self::normalizer()->isBlank(new Document([new Block('b', 'header', ['text' => '', 'level' => 9])]));
    }
}
