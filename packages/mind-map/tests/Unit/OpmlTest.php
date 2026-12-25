<?php

declare(strict_types=1);

namespace Phil\MindMap\Tests\Unit;

use Phil\MindMap\Exception\InvalidMindMap;
use Phil\MindMap\Format\Draft;
use Phil\MindMap\Format\MindMapJson;
use Phil\MindMap\Format\Opml;
use Phil\MindMap\Format\TopicBudget;
use Phil\MindMap\Format\Xml;
use Phil\MindMap\MindMap;
use Phil\MindMap\Topic;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

#[CoversClass(Opml::class)]
#[CoversClass(Xml::class)]
#[CoversClass(Draft::class)]
#[CoversClass(TopicBudget::class)]
final class OpmlTest extends TestCase
{
    private const string PLOT = <<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <opml version="2.0">
          <head>
            <title>The plot</title>
            <expansionState>0,2</expansionState>
          </head>
          <body>
            <outline text="The plot">
              <outline text="Act 1">
                <outline text="The heist"/>
                <outline text="The escape"/>
              </outline>
              <outline text="Act 2 &amp; &lt;3&gt;">
                <outline text="The end"/>
              </outline>
            </outline>
          </body>
        </opml>

        XML;

    public function testAMapIsWrittenWithItsFoldsAsTheExpansionState(): void
    {
        $map = new MindMap(new Topic('plot', 'The plot', [
            new Topic('act1', 'Act 1', [new Topic('heist', 'The heist'), new Topic('escape', 'The escape')], true),
            new Topic('act2', 'Act 2 & <3>', [new Topic('end', 'The end')]),
        ]));

        self::assertSame(self::PLOT, Opml::encode($map));
    }

    public function testAMapReadKeepsItsTextsAndFoldsWithFreshIds(): void
    {
        $map = Opml::decode(self::PLOT, new Randomizer(new Mt19937(1)));

        self::assertSame(['The plot', 'Act 1', 'The heist', 'The escape', 'Act 2 & <3>', 'The end'], $this->texts($map));
        self::assertTrue($map->root->children[0]->folded);
        self::assertFalse($map->root->children[1]->folded);
        self::assertFalse($map->root->folded);
        self::assertSame(self::PLOT, Opml::encode($map));
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/D', $map->root->id);
        self::assertSame(MindMapJson::encode($map), MindMapJson::encode(Opml::decode(self::PLOT, new Randomizer(new Mt19937(1)))));
    }

    public function testWithoutAnExpansionStateNothingIsFolded(): void
    {
        $map = Opml::decode('<opml version="1.0"><body><outline text="Root"><outline text="A"><outline text="B"/></outline></outline></body></opml>');

        self::assertFalse($map->root->folded);
        self::assertFalse($map->root->children[0]->folded);
    }

    public function testAnEmptyExpansionStateFoldsEveryParent(): void
    {
        $map = Opml::decode('<opml><head><expansionState/></head><body><outline text="Root"><outline text="A"><outline text="B"/></outline></outline></body></opml>');

        self::assertTrue($map->root->folded);
        self::assertFalse($map->root->children[0]->folded);
    }

    public function testTheExpansionStateCountsOnlyTheLinesShown(): void
    {
        // Line 0 is the root, 1 is A (closed, so B is not shown), 2 is C, 3 is D.
        $map = Opml::decode('<opml><head><expansionState> 0, x, 1x9, 1x, 2 ,,9</expansionState></head><body><outline text="Root"><outline text="A"><outline text="B"/></outline><outline text="C"><outline text="D"><outline text="E"/></outline></outline></outline></body></opml>');

        self::assertFalse($map->root->folded);
        self::assertTrue($map->root->children[0]->folded);
        self::assertFalse($map->root->children[1]->folded);
        self::assertTrue($map->root->children[1]->children[0]->folded);
    }

    public function testALeafBeforeAParentStillCountsItsLine(): void
    {
        $map = Opml::decode('<opml><head><expansionState>0</expansionState></head><body><outline text="Root"><outline text="A"/><outline text="B"><outline text="C"/></outline></outline></body></opml>');

        self::assertTrue($map->root->children[1]->folded);
    }

    public function testLineNumbersWithLeadingZerosAreRead(): void
    {
        $map = Opml::decode('<opml><head><expansionState>00,02</expansionState></head><body><outline text="Root"><outline text="A"/><outline text="B"><outline text="C"/></outline></outline></body></opml>');

        self::assertFalse($map->root->folded);
        self::assertFalse($map->root->children[1]->folded);
    }

    public function testALeafWritesNoExpansionState(): void
    {
        self::assertStringNotContainsString('expansionState', Opml::encode(new MindMap(new Topic('r', 'Alone'))));
        self::assertStringContainsString('<expansionState></expansionState>', Opml::encode(new MindMap(new Topic('r', 'Root', [new Topic('a', 'A')], true))));
    }

    public function testSeveralTopOutlinesBecomeTheChildrenOfTheTitle(): void
    {
        $map = Opml::decode('<opml><head><title>Ideas</title></head><body><outline text="One"/><outline text="Two"/></body></opml>');

        self::assertSame(['Ideas', 'One', 'Two'], $this->texts($map));
    }

    public function testOneTopOutlineIsTheRootWhateverTheTitle(): void
    {
        $map = Opml::decode('<opml><head><title>Ideas</title></head><body><outline text="One"/></body></opml>');

        self::assertSame(['One'], $this->texts($map));
    }

    public function testTextsAreNormalized(): void
    {
        $map = Opml::decode('<opml><body><outline text="  Two&#10;lines "/></body></opml>');

        self::assertSame('Two lines', $map->root->text);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidFiles(): iterable
    {
        yield 'empty' => [" \n", 'The mind map is invalid: it is empty.'];
        yield 'not XML' => ['<opml><body>', 'The mind map is invalid: it is not well-formed XML (Premature end of data in tag body line 1).'];
        yield 'a document type' => ['<!DOCTYPE opml [<!ENTITY a "aaaa">]><opml><body><outline text="&a;"/></body></opml>', 'The mind map is invalid: a document type declaration is refused.'];
        yield 'a document type in lower case' => ['<!doctype opml><opml/>', 'The mind map is invalid: a document type declaration is refused.'];
        yield 'a document type in UTF-16' => ["\xFF\xFE".implode("\0", str_split('<!DOCTYPE opml [<!ENTITY a "aaaa">]><opml><body><outline text="&a;"/></body></opml>'))."\0", 'The mind map is invalid: a document type declaration is refused.'];
        yield 'another root' => ['<html><body/></html>', 'The mind map is invalid: its root element is not <opml>.'];
        yield 'no body' => ['<opml><head/></opml>', 'The mind map is invalid: an OPML file has a <body>.'];
        yield 'no outline' => ['<opml><body/></opml>', 'The mind map is invalid: an outline holds a topic at least.'];
        yield 'two outlines without a title' => ['<opml><body><outline text="A"/><outline text="B"/></body></opml>', 'The mind map is invalid: an outline of several top items needs a title, which becomes the root.'];
        yield 'two outlines with a head but no title' => ['<opml><head/><body><outline text="A"/><outline text="B"/></body></opml>', 'The mind map is invalid: an outline of several top items needs a title, which becomes the root.'];
        yield 'an outline without text' => ['<opml><body><outline text="A"><outline text="B"/><outline/></outline></body></opml>', 'The mind map is invalid at body.outline[0].outline[1]: a topic has a text.'];
        yield 'an empty title' => ['<opml><head><title> </title></head><body><outline text="A"/><outline text="B"/></body></opml>', 'The mind map is invalid at title: a topic has a text.'];
        yield 'an undeclared entity' => ['<opml><body><outline text="&nbsp;"/></body></opml>', "The mind map is invalid: it is not well-formed XML (Entity 'nbsp' not defined)."];
    }

    #[DataProvider('invalidFiles')]
    public function testAnInvalidFileIsRefused(string $opml, string $message): void
    {
        try {
            Opml::decode($opml);
            self::fail('It was read.');
        } catch (InvalidMindMap $invalidMindMap) {
            self::assertSame($message, $invalidMindMap->getMessage());
        }
    }

    public function testParsingLeavesTheErrorHandlingOfLibxmlAsItWas(): void
    {
        $previous = libxml_use_internal_errors(false);

        try {
            Opml::decode('<opml><body>');
        } catch (InvalidMindMap) {
        }

        self::assertFalse(libxml_use_internal_errors($previous));
        self::assertFalse(libxml_get_last_error());
    }

    public function testAnOutlineOfTenThousandTopicsIsReadAndOneMoreRefused(): void
    {
        $outlines = str_repeat('<outline text="Topic"/>', 9999);
        self::assertSame(10000, Opml::decode('<opml><body><outline text="Root">'.$outlines.'</outline></body></opml>')->count());

        $this->expectExceptionObject(InvalidMindMap::because('a mind map holds at most 10000 topics'));
        Opml::decode('<opml><body><outline text="Root">'.$outlines.'<outline text="One more"/></outline></body></opml>');
    }

    public function testOnlyOutlinesAreRead(): void
    {
        $map = Opml::decode('<opml><body><outline text="Root" type="link" url="https://example.org"><note>Nope</note><outline text="A"/></outline></body></opml>');

        self::assertSame(['Root', 'A'], $this->texts($map));
    }

    /**
     * @return list<string>
     */
    private function texts(MindMap $map): array
    {
        return array_map(static fn (Topic $topic): string => $topic->text, $map->topics());
    }
}
