<?php

declare(strict_types=1);

namespace Phil\MindMap\Tests\Unit;

use Phil\MindMap\Exception\InvalidMindMap;
use Phil\MindMap\Format\Draft;
use Phil\MindMap\Format\Freeplane;
use Phil\MindMap\Format\MindMapJson;
use Phil\MindMap\Format\TopicBudget;
use Phil\MindMap\Format\Xml;
use Phil\MindMap\MindMap;
use Phil\MindMap\Topic;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

#[CoversClass(Freeplane::class)]
#[CoversClass(Xml::class)]
#[CoversClass(Draft::class)]
#[CoversClass(TopicBudget::class)]
final class FreeplaneTest extends TestCase
{
    private const string PLOT = <<<'XML'
        <map version="freeplane 1.9.13">
          <node TEXT="The plot" ID="plot">
            <node TEXT="Act 1" ID="act1" FOLDED="true">
              <node TEXT="The heist" ID="heist"/>
              <node TEXT="The escape" ID="escape"/>
            </node>
            <node TEXT="Act 2 &amp; &lt;3&gt;" ID="act2"/>
          </node>
        </map>

        XML;

    public function testAMapIsWrittenAsFreeplaneWritesIt(): void
    {
        $map = new MindMap(new Topic('plot', 'The plot', [
            new Topic('act1', 'Act 1', [new Topic('heist', 'The heist'), new Topic('escape', 'The escape')], true),
            new Topic('act2', 'Act 2 & <3>', folded: true),
        ]));

        self::assertSame(self::PLOT, Freeplane::encode($map));
    }

    public function testAMapReadKeepsItsIdsTextsAndFolds(): void
    {
        $map = Freeplane::decode(self::PLOT);

        self::assertSame(self::PLOT, Freeplane::encode($map));
        self::assertSame('{"mind-map":1,"root":{"id":"plot","text":"The plot","children":[{"id":"act1","text":"Act 1","folded":true,"children":[{"id":"heist","text":"The heist"},{"id":"escape","text":"The escape"}]},{"id":"act2","text":"Act 2 & <3>"}]}}', MindMapJson::encode($map));
    }

    public function testAFileOfFreeplaneIsRead(): void
    {
        $mm = <<<'XML'
            <map version="freeplane 1.11.5">
            <!--To view this file, download free mind mapping software Freeplane from https://www.freeplane.org -->
            <attribute_registry SHOW_ATTRIBUTES="hide"/>
            <node LOCALIZED_TEXT="new_mindmap" FOLDED="false" ID="ID_1090958577" CREATED="1409210000000" MODIFIED="1409210000000">
            <hook NAME="MapStyle"><map_styles/></hook>
            <font SIZE="16"/>
            <node TEXT="Plain" POSITION="right" ID="ID_1723255651">
            <icon BUILTIN="idea"/>
            <richcontent TYPE="NOTE"><html><body><p>A note</p></body></html></richcontent>
            </node>
            <node POSITION="left" ID="ID_1">
            <richcontent TYPE="NOTE"><html><body>Not this</body></html></richcontent>
            <richcontent TYPE="NODE"><html><head><style>p { color: red }</style></head><body><p>Rich</p><p>text</p></body></html></richcontent>
            </node>
            <node ID="ID_2"><richcontent><html><body>FreeMind <b>rich</b></body></html></richcontent></node>
            <node ID="ID_3"><richcontent TYPE="NODE"><p>No body</p></richcontent></node>
            </node>
            </map>
            XML;

        $map = Freeplane::decode($mm);

        self::assertSame(['new_mindmap', 'Plain', 'Rich text', 'FreeMind rich', 'No body'], array_map(static fn (Topic $topic): string => $topic->text, $map->topics()));
        self::assertSame(['ID_1090958577', 'ID_1723255651', 'ID_1', 'ID_2', 'ID_3'], array_map(static fn (Topic $topic): string => $topic->id, $map->topics()));
        self::assertFalse($map->root->folded);
    }

    public function testAnIdInvalidOrTakenIsReplaced(): void
    {
        $map = Freeplane::decode('<map><node TEXT="Root" ID="a"><node TEXT="Again" ID="a"/><node TEXT="Bad" ID="not valid"/><node TEXT="None"/></node></map>', new Randomizer(new Mt19937(3)));

        self::assertSame('a', $map->root->id);
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/D', $map->root->children[0]->id);
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/D', $map->root->children[1]->id);
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/D', $map->root->children[2]->id);
    }

    public function testAnIdReadLaterIsNeverGivenAsAFreshOne(): void
    {
        $fresh = sodium_bin2hex(new Randomizer(new Mt19937(5))->getBytes(8));

        $map = Freeplane::decode(\sprintf('<map><node TEXT="Root"><node TEXT="Kept" ID="%s"/></node></map>', $fresh), new Randomizer(new Mt19937(5)));

        self::assertSame($fresh, $map->root->children[0]->id);
        self::assertNotSame($fresh, $map->root->id);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidFiles(): iterable
    {
        yield 'another root' => ['<opml/>', 'The mind map is invalid: its root element is not <map>.'];
        yield 'no node' => ['<map version="freeplane 1.9.13"/>', 'The mind map is invalid: a Freeplane map holds one root <node>.'];
        yield 'two root nodes' => ['<map><node TEXT="A"/><node TEXT="B"/></map>', 'The mind map is invalid: a Freeplane map holds one root <node>.'];
        yield 'a node without text' => ['<map><node TEXT="A"><node TEXT="B"/><node ID="x"/></node></map>', 'The mind map is invalid at node.node[1]: a topic has a text.'];
        yield 'a note but no text' => ['<map><node><richcontent TYPE="NOTE"><html><body>Note</body></html></richcontent></node></map>', 'The mind map is invalid at node: a topic has a text.'];
    }

    #[DataProvider('invalidFiles')]
    public function testAnInvalidFileIsRefused(string $mm, string $message): void
    {
        try {
            Freeplane::decode($mm);
            self::fail('It was read.');
        } catch (InvalidMindMap $invalidMindMap) {
            self::assertSame($message, $invalidMindMap->getMessage());
        }
    }

    public function testAMapTooDeepIsRefusedWithThePath(): void
    {
        $mm = '<map>'.str_repeat('<node TEXT="Level">', 65).str_repeat('</node>', 65).'</map>';

        $this->expectExceptionObject(InvalidMindMap::at('node'.str_repeat('.node[0]', 64), 'a mind map is at most 64 levels deep'));

        Freeplane::decode($mm);
    }

    public function testAMapTooLargeIsRefused(): void
    {
        $mm = '<map><node TEXT="Root">'.str_repeat('<node TEXT="Topic"/>', 10000).'</node></map>';

        $this->expectExceptionObject(InvalidMindMap::because('a mind map holds at most 10000 topics'));

        Freeplane::decode($mm);
    }

    public function testTheLargestMapIsRead(): void
    {
        $mm = '<map><node TEXT="Root">'.str_repeat('<node TEXT="Topic"/>', 9999).'</node></map>';

        self::assertSame(10000, Freeplane::decode($mm)->count());
    }
}
