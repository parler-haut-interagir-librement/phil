<?php

declare(strict_types=1);

namespace Phil\MindMap\Tests\Unit;

use Phil\MindMap\Exception\InvalidMindMap;
use Phil\MindMap\Format\Draft;
use Phil\MindMap\Format\MarkdownOutline;
use Phil\MindMap\Format\MindMapJson;
use Phil\MindMap\Format\TopicBudget;
use Phil\MindMap\MindMap;
use Phil\MindMap\Topic;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

#[CoversClass(MarkdownOutline::class)]
#[CoversClass(Draft::class)]
#[CoversClass(TopicBudget::class)]
final class MarkdownOutlineTest extends TestCase
{
    private const string PLOT = <<<'MARKDOWN'
        # The plot

        - Act 1 <!-- markmap: fold -->
          - The heist
          - The escape
        - Act 2
          - The end

        MARKDOWN;

    public function testAMapIsWrittenAsAHeadingAndAList(): void
    {
        $map = new MindMap(new Topic('plot', 'The plot', [
            new Topic('act1', 'Act 1', [new Topic('heist', 'The heist'), new Topic('escape', 'The escape')], true),
            new Topic('act2', 'Act 2', [new Topic('end', 'The end', folded: true)]),
        ]));

        self::assertSame(self::PLOT, MarkdownOutline::encode($map));
    }

    public function testAMapReadKeepsItsTextsAndFoldsWithFreshIds(): void
    {
        $map = MarkdownOutline::decode(self::PLOT, new Randomizer(new Mt19937(1)));

        self::assertSame(['The plot', 'Act 1', 'The heist', 'The escape', 'Act 2', 'The end'], $this->texts($map));
        self::assertTrue($map->root->children[0]->folded);
        self::assertFalse($map->root->children[1]->folded);
        self::assertSame(self::PLOT, MarkdownOutline::encode($map));
        self::assertSame(MindMapJson::encode($map), MindMapJson::encode(MarkdownOutline::decode(self::PLOT, new Randomizer(new Mt19937(1)))));
    }

    public function testAFoldedRootIsWrittenOnItsHeading(): void
    {
        $map = new MindMap(new Topic('r', 'Root', [new Topic('a', 'A')], true));

        self::assertSame("# Root <!-- markmap: fold -->\n\n- A\n", MarkdownOutline::encode($map));
        self::assertTrue(MarkdownOutline::decode(MarkdownOutline::encode($map))->root->folded);
        self::assertSame("# Alone\n\n", MarkdownOutline::encode(new MindMap(new Topic('r', 'Alone'))));
    }

    public function testHeadingsNestByLevelAndListsUnderThem(): void
    {
        $markdown = "## Root ##\n### Part one\n* A\n    + A.1\n  - A.2\n1. B\n### Part two\n2) C\n#### Deep\n## Back to the top\n";

        $map = MarkdownOutline::decode("# Title\n".$markdown);

        self::assertSame(
            '{"Title":{"Root":{"Part one":{"A":{"A.1":[],"A.2":[]},"B":[]},"Part two":{"C":[],"Deep":[]}},"Back to the top":[]}}',
            json_encode(self::tree($map->root)),
        );
    }

    public function testAnItemIndentedLessThanItsSiblingsStillFollowsTheNearestLowerLine(): void
    {
        $map = MarkdownOutline::decode("- Root\n    - Deep\n  - Shallow\n");

        self::assertSame('{"Root":{"Deep":[],"Shallow":[]}}', json_encode(self::tree($map->root)));
    }

    public function testTabsIndentToTheNextStopOfFour(): void
    {
        // Each group: a parent indented one less than the tab gives, the tabbed item, a child indented one more.
        $markdown = "# R\n## G1\n   - P1\n\t- T1\n     - S1\n## G2\n   - P2\n   \t- T2\n     - S2\n## G3\n       - P3\n    \t- T3\n         - S3\n## G4\n    - P4\n\t - T4\n      - S4\n";

        self::assertSame(
            '{"R":{"G1":{"P1":{"T1":{"S1":[]}}},"G2":{"P2":{"T2":{"S2":[]}}},"G3":{"P3":{"T3":{"S3":[]}}},"G4":{"P4":{"T4":{"S4":[]}}}}}',
            json_encode(self::tree(MarkdownOutline::decode($markdown)->root)),
        );
    }

    public function testATabAfterTheMarkerStartsTheText(): void
    {
        self::assertSame('Root', MarkdownOutline::decode("-\tRoot")->root->text);
    }

    public function testIndentedLinesContinueTheTextAndBlankLinesAreSkipped(): void
    {
        $map = MarkdownOutline::decode("\r\n- A long\r\n  topic \\*here\\*\r\n\r\n  - Child\r   of it\n");

        self::assertSame(['A long topic *here*', 'Child of it'], $this->texts($map));
    }

    public function testLineNumbersCountEveryKindOfBreak(): void
    {
        foreach (["- A\r\nbad", "- A\rbad", "- A\nbad"] as $markdown) {
            try {
                MarkdownOutline::decode($markdown);
                self::fail('It was read.');
            } catch (InvalidMindMap $invalidMindMap) {
                self::assertSame('line 2', $invalidMindMap->path);
            }
        }
    }

    public function testALineOfSpacesIsBlank(): void
    {
        self::assertSame(['A'], self::texts(MarkdownOutline::decode("   \n- A\n")));
    }

    public function testTooManyTopicsAreRefusedBeforeTheRestIsRead(): void
    {
        $this->expectExceptionObject(InvalidMindMap::because('a mind map holds at most 10000 topics'));

        MarkdownOutline::decode("# Root\n".str_repeat("- Topic\n", 10000)."not an item\n");
    }

    public function testEscapesAndEntitiesAreRead(): void
    {
        $map = MarkdownOutline::decode('- \\# Not a heading \\*not bold\\* \\a &amp; &#233; &#x41; &copy; &apos; &quot; &nope; \\&amp; **kept**');

        self::assertSame('# Not a heading *not bold* \\a & é A © \' " &nope; &amp; **kept**', $map->root->text);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function escapes(): iterable
    {
        yield 'plain' => ['A plain idea, 2. too', 'A plain idea, 2. too'];
        yield 'marks' => ['a\\b `c` *d* _e_ [f] <g> &h ~i~ |j|', 'a\\\\b \\`c\\` \\*d\\* \\_e\\_ \\[f\\] \\<g\\> \\&h \\~i\\~ \\|j\\|'];
        yield 'a heading' => ['# One', '\\# One'];
        yield 'a hyphen' => ['- One', '\\- One'];
        yield 'a plus' => ['+ One', '\\+ One'];
        yield 'a numbered item' => ['12. One', '12\\. One'];
        yield 'a numbered item with a parenthesis' => ['3) One', '3\\) One'];
        yield 'a number alone' => ['2026', '2026'];
        yield 'a closing hash' => ['C #', 'C \\#'];
        yield 'a single hash' => ['#', '\\#'];
        yield 'an escaped hash at the end' => ['a\\#', 'a\\\\#'];
        yield 'a hash then text' => ['#1 idea', '\\#1 idea'];
    }

    #[DataProvider('escapes')]
    public function testTextsAreEscapedAndReadBack(string $text, string $escaped): void
    {
        self::assertSame($escaped, MarkdownOutline::escape($text));

        $map = new MindMap(new Topic('r', $text, [new Topic('c', $text)]));
        self::assertSame([$text, $text], $this->texts(MarkdownOutline::decode(MarkdownOutline::encode($map))));
    }

    public function testTheFoldCommentOfAFileIsReadLoosely(): void
    {
        $map = MarkdownOutline::decode("- Root<!--markmap:fold-->\n  - A   <!--  markmap:   fold  -->  \n    - B\n");

        self::assertSame(['Root', 'A', 'B'], $this->texts($map));
        self::assertTrue($map->root->folded);
        self::assertTrue($map->root->children[0]->folded);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidOutlines(): iterable
    {
        yield 'empty' => ["\n\n", 'The mind map is invalid: an outline holds a topic at least.'];
        yield 'a paragraph' => ["- Root\nSome text\n", 'The mind map is invalid at line 2: a line of an outline is a heading or a list item.'];
        yield 'an indented paragraph first' => ['  Some text', 'The mind map is invalid at line 1: a line of an outline is a heading or a list item.'];
        yield 'a hash without space' => ['#Root', 'The mind map is invalid at line 1: a line of an outline is a heading or a list item.'];
        yield 'seven hashes' => ['####### Root', 'The mind map is invalid at line 1: a line of an outline is a heading or a list item.'];
        yield 'a heading indented by four' => ['    # Root', 'The mind map is invalid at line 1: a line of an outline is a heading or a list item.'];
        yield 'a marker without space' => ['-Root', 'The mind map is invalid at line 1: a line of an outline is a heading or a list item.'];
        yield 'a number too long' => ['1234567890. Root', 'The mind map is invalid at line 1: a line of an outline is a heading or a list item.'];
        yield 'two top items' => ["- A\n- B\n", 'The mind map is invalid: an outline of several top items needs a title, which becomes the root.'];
        yield 'an empty item' => ["- A\n  -\n", 'The mind map is invalid at line 2: a topic has a text.'];
        yield 'an empty heading' => ["#\n", 'The mind map is invalid at line 1: a topic has a text.'];
        yield 'only a fold' => ["- A\n  - <!-- markmap: fold -->\n", 'The mind map is invalid at line 2: a topic has a text.'];
    }

    #[DataProvider('invalidOutlines')]
    public function testAnInvalidOutlineIsRefused(string $markdown, string $message): void
    {
        try {
            MarkdownOutline::decode($markdown);
            self::fail('It was read.');
        } catch (InvalidMindMap $invalidMindMap) {
            self::assertSame($message, $invalidMindMap->getMessage());
        }
    }

    public function testAnOutlineOfTenThousandTopicsIsReadAndOneMoreRefused(): void
    {
        $items = str_repeat("- Topic\n", 9999);
        self::assertSame(10000, MarkdownOutline::decode("# Root\n".$items)->count());

        $this->expectExceptionObject(InvalidMindMap::because('a mind map holds at most 10000 topics'));
        MarkdownOutline::decode("# Root\n".$items."- One more\n");
    }

    public function testAnOutlineTooDeepIsRefusedWithTheLine(): void
    {
        $lines = [];
        for ($level = 0; $level < 65; ++$level) {
            $lines[] = str_repeat('  ', $level).'- Level';
        }

        $this->expectExceptionObject(InvalidMindMap::at('line 65', 'a mind map is at most 64 levels deep'));

        MarkdownOutline::decode(implode("\n", $lines));
    }

    /**
     * @return list<string>
     */
    private function texts(MindMap $map): array
    {
        return array_map(static fn (Topic $topic): string => $topic->text, $map->topics());
    }

    /**
     * @return array<string, mixed>
     */
    private static function tree(Topic $topic): array
    {
        $children = [];
        foreach ($topic->children as $child) {
            $children += self::tree($child);
        }

        return [$topic->text => $children];
    }
}
