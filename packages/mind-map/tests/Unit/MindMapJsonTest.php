<?php

declare(strict_types=1);

namespace Phil\MindMap\Tests\Unit;

use Phil\MindMap\Exception\InvalidMindMap;
use Phil\MindMap\Format\Input;
use Phil\MindMap\Format\MindMapJson;
use Phil\MindMap\MindMap;
use Phil\MindMap\Topic;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(MindMapJson::class)]
#[CoversClass(Input::class)]
final class MindMapJsonTest extends TestCase
{
    private const string PLOT = '{"mind-map":1,"root":{"id":"plot","text":"The plot","children":[{"id":"act1","text":"Act 1","folded":true,"children":[{"id":"heist","text":"The heist"},{"id":"escape","text":"The escape"}]},{"id":"act2","text":"Act 2"}]}}';

    public function testAMapIsWrittenCompactWithOnlyWhatItHolds(): void
    {
        $map = MindMapTest::plot()->withFolded('act1', true);

        self::assertSame(self::PLOT, MindMapJson::encode($map));
        self::assertSame(self::PLOT, MindMapJson::encode(MindMapJson::decode(self::PLOT)));
    }

    public function testAMapIsWrittenIndentedOnRequest(): void
    {
        $json = MindMapJson::encode(new MindMap(new Topic('r', 'Ré/sumé')), pretty: true);

        self::assertSame("{\n    \"mind-map\": 1,\n    \"root\": {\n        \"id\": \"r\",\n        \"text\": \"Ré/sumé\"\n    }\n}", $json);
    }

    public function testTheArrayFormIsTheJsonForm(): void
    {
        $array = MindMapJson::toArray(new MindMap(new Topic('r', 'Root', [new Topic('c', 'Child')], true)));

        self::assertSame(['mind-map' => 1, 'root' => ['id' => 'r', 'text' => 'Root', 'folded' => true, 'children' => [['id' => 'c', 'text' => 'Child']]]], $array);
        self::assertSame($array, MindMapJson::toArray(MindMapJson::fromArray($array)));
    }

    public function testFoldedAndChildrenMayBeWrittenExplicitly(): void
    {
        $map = MindMapJson::decode('{"root":{"id":"r","text":"Root","folded":false,"children":[]},"mind-map":1}');

        self::assertFalse($map->root->folded);
        self::assertTrue($map->root->isLeaf());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidDocuments(): iterable
    {
        yield 'not JSON' => ['{', 'The mind map is invalid: it is not JSON (Syntax error).'];
        yield 'a string' => ['"map"', 'The mind map is invalid: a mind map is an object.'];
        yield 'an unknown field' => ['{"mind-map":1,"root":{"id":"r","text":"R"},"title":"T"}', 'The mind map is invalid at title: a mind map holds only "mind-map" and "root".'];
        yield 'a list' => ['[1]', 'The mind map is invalid at 0: a mind map holds only "mind-map" and "root".'];
        yield 'no version' => ['{"root":{"id":"r","text":"R"}}', 'The mind map is invalid at mind-map: the version of the format is 1.'];
        yield 'another version' => ['{"mind-map":2,"root":{"id":"r","text":"R"}}', 'The mind map is invalid at mind-map: the version of the format is 1.'];
        yield 'the version as a string' => ['{"mind-map":"1","root":{"id":"r","text":"R"}}', 'The mind map is invalid at mind-map: the version of the format is 1.'];
        yield 'no root' => ['{"mind-map":1}', 'The mind map is invalid at root: a topic is an object with an id and a text.'];
        yield 'a root of text' => ['{"mind-map":1,"root":"R"}', 'The mind map is invalid at root: a topic is an object with an id and a text.'];
        yield 'an unknown topic field' => ['{"mind-map":1,"root":{"id":"r","text":"R","color":"red"}}', 'The mind map is invalid at root.color: a topic holds only "id", "text", "folded" and "children".'];
        yield 'an id of a number' => ['{"mind-map":1,"root":{"id":1,"text":"R"}}', 'The mind map is invalid at root.id: an id is a string.'];
        yield 'no text' => ['{"mind-map":1,"root":{"id":"r"}}', 'The mind map is invalid at root.text: a text is a string.'];
        yield 'folded as a string' => ['{"mind-map":1,"root":{"id":"r","text":"R","folded":"yes"}}', 'The mind map is invalid at root.folded: folded is true or false.'];
        yield 'children as an object' => ['{"mind-map":1,"root":{"id":"r","text":"R","children":{"a":{"id":"a","text":"A"}}}}', 'The mind map is invalid at root.children: the children are a list.'];
        yield 'children as a string' => ['{"mind-map":1,"root":{"id":"r","text":"R","children":"A"}}', 'The mind map is invalid at root.children: the children are a list.'];
        yield 'a child that is no topic' => ['{"mind-map":1,"root":{"id":"r","text":"R","children":[{"id":"a","text":"A"},3]}}', 'The mind map is invalid at root.children[1]: a topic is an object with an id and a text.'];
        yield 'an invalid text' => ['{"mind-map":1,"root":{"id":"r","text":"R","children":[{"id":"a","text":" A"}]}}', 'The mind map is invalid at root.children[0].text: a text is one line, its spaces single, none at either end.'];
        yield 'an id taken twice' => ['{"mind-map":1,"root":{"id":"r","text":"R","children":[{"id":"r","text":"A"}]}}', 'The mind map is invalid at root.children[0].id: the id "r" is already taken by root.'];
    }

    #[DataProvider('invalidDocuments')]
    public function testAnInvalidDocumentIsRefusedWithTheField(string $json, string $message): void
    {
        try {
            MindMapJson::decode($json);
            self::fail('It was read.');
        } catch (InvalidMindMap $invalidMindMap) {
            self::assertSame($message, $invalidMindMap->getMessage());
        }
    }

    public function testTheDeepestMapIsReadEvenWithAnEmptyListOfChildren(): void
    {
        $json = MindMapJson::encode($this->chain(64));

        self::assertSame(64, MindMapJson::decode($json)->count());
        self::assertSame(64, MindMapJson::decode(str_replace('"text":"Last"', '"text":"Last","children":[]', $json))->count());
    }

    public function testADocumentOneLevelTooDeepIsRefusedAsJson(): void
    {
        $this->expectExceptionObject(InvalidMindMap::because('it is not JSON (Maximum stack depth exceeded)'));

        MindMapJson::decode(str_replace('"text":"Last"', '"text":"Last","children":[{"id":"t64","text":"Deeper"}]', MindMapJson::encode($this->chain(64))));
    }

    public function testADocumentLargerThanEightMegabytesIsRefusedUnread(): void
    {
        self::assertSame(8 * 1024 * 1024, Input::MAX_BYTES);
        self::assertSame(str_repeat(' ', Input::MAX_BYTES), Input::check(str_repeat(' ', Input::MAX_BYTES)));

        $this->expectExceptionObject(InvalidMindMap::because('a file read is at most 8388608 bytes'));

        MindMapJson::decode(str_repeat(' ', Input::MAX_BYTES + 1));
    }

    private function chain(int $levels): MindMap
    {
        $topic = new Topic('t'.($levels - 1), 'Last');

        for ($level = $levels - 2; $level >= 0; --$level) {
            $topic = new Topic('t'.$level, 'Level', [$topic]);
        }

        return new MindMap($topic);
    }
}
