<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Tests\Unit;

use Phil\ContentTemplates\Exception\InvalidFill;
use Phil\ContentTemplates\Exception\UnknownSection;
use Phil\ContentTemplates\MarkdownSections;
use Phil\ContentTemplates\SectionPreview;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MarkdownSections::class)]
#[CoversClass(SectionPreview::class)]
#[CoversClass(UnknownSection::class)]
#[CoversClass(InvalidFill::class)]
final class MarkdownSectionsTest extends TestCase
{
    private const string GUIDE = <<<'MD'
        # Guide

        ## Opening hours

        Every weekend.

        ### Saturday

        9:00 to 17:00

        ### Sunday ###

        ```
        ## Not a heading
        ```

        ~~~~
        ```
        # Still code
        ~~~~

        ## Access

        Bus 12, then walk.

        MD;

    public function testThePreviewNamesTheSubsectionsAndWhereItStops(): void
    {
        self::assertEquals(new SectionPreview('Opening hours', 2, ['Saturday', 'Sunday'], 'Access'), new MarkdownSections()->preview(self::GUIDE, '  Opening hours '));
        self::assertEquals(new SectionPreview('Access', 2, [], null), new MarkdownSections()->preview(self::GUIDE, 'Access'));
        self::assertEquals(new SectionPreview('Guide', 1, ['Opening hours', 'Saturday', 'Sunday', 'Access'], null), new MarkdownSections()->preview(self::GUIDE, 'Guide'));
        self::assertEquals(new SectionPreview('Saturday', 3, [], 'Sunday'), new MarkdownSections()->preview(self::GUIDE, 'Saturday'));
    }

    public function testReplacingKeepsTheHeadingAndWhatFollows(): void
    {
        self::assertSame(<<<'MD'
            # Guide

            ## Opening hours

            ### Saturday

            10:00 to 16:00

            ## Access

            Bus 12, then walk.

            MD, new MarkdownSections()->replace(self::GUIDE, 'Opening hours', "\n### Saturday\n\n10:00 to 16:00\n\n"));
    }

    public function testReplacingTheLastSection(): void
    {
        self::assertSame("# A\n\nx\n\n## B\n\nnew\n", new MarkdownSections()->replace("# A\n\nx\n\n## B\n\nold\n", 'B', 'new'));
        self::assertSame("# A\n\nx\n\n## B\n\nnew\n", new MarkdownSections()->replace("# A\n\nx\n\n## B", 'B', 'new'));
    }

    public function testReplacingWithNothingEmptiesTheSection(): void
    {
        self::assertSame("## A\n\n## B\nb\n", new MarkdownSections()->replace("## A\r\nold\n## B\nb\n", 'A', " \n"));
    }

    public function testHeadingForms(): void
    {
        $document = "   ## Indented\nx\n#### Deep #\ny\n#Not\n####### Seven\n    ## Code\n## Indented\nz\n#\n";

        self::assertEquals(new SectionPreview('Indented', 2, ['Deep'], 'Indented'), new MarkdownSections()->preview($document, 'Indented'));
        self::assertEquals(new SectionPreview('', 1, [], null), new MarkdownSections()->preview($document, ''));
        self::assertEquals(new SectionPreview('Deep', 4, [], 'Indented'), new MarkdownSections()->preview($document, 'Deep'));
    }

    public function testAFenceClosesOnlyWithItsOwnMarkerAndLength(): void
    {
        $document = "````\n```\n## A\n~~~\n```` x\n````\n## A\nreal\n";

        self::assertEquals(new SectionPreview('A', 2, [], null), new MarkdownSections()->preview($document, 'A'));
        self::assertSame("````\n```\n## A\n~~~\n```` x\n````\n## A\n\nnew\n", new MarkdownSections()->replace($document, 'A', 'new'));
    }

    public function testIndentedFences(): void
    {
        self::assertEquals(new SectionPreview('A', 2, [], null), new MarkdownSections()->preview("   ```\n## A\n  ```\n## A\n", 'A'));
        self::assertSame("   ```\n## A\n  ```\n## A\n\nx\n", new MarkdownSections()->replace("   ```\n## A\n  ```\n## A\n", 'A', 'x'));
        self::assertEquals(new SectionPreview('B', 2, [], null), new MarkdownSections()->preview("```\n ```a\n## A\n```\n## B\n", 'B'));
        self::assertEquals(new SectionPreview('B', 2, [], null), new MarkdownSections()->preview("```\n## A\n```  \r\n## B\n", 'B'));
    }

    public function testTheFirstHeadingOfTheTextIsUsed(): void
    {
        self::assertSame("## A\n\nnew\n\n## A\nsecond\n", new MarkdownSections()->replace("## A\nfirst\n## A\nsecond\n", 'A', 'new'));
    }

    public function testAnUnknownHeadingThrows(): void
    {
        $this->expectException(UnknownSection::class);
        $this->expectExceptionMessageIsOrContains('The document holds no heading "Not a heading".');

        new MarkdownSections()->preview(self::GUIDE, ' Not a heading ');
    }

    public function testAnUnknownHeadingCannotBeReplaced(): void
    {
        $this->expectException(UnknownSection::class);

        new MarkdownSections()->replace('', 'A', 'x');
    }

    public function testTheLargestDocument(): void
    {
        $document = "## A\n".str_repeat('x', 1_048_571);

        self::assertSame(2, new MarkdownSections()->preview($document, 'A')->level);
    }

    public function testATooLargeDocumentThrows(): void
    {
        $this->expectException(InvalidFill::class);
        $this->expectExceptionMessageIsOrContains('The document is longer than 1 MiB.');

        new MarkdownSections()->preview("## A\n".str_repeat('x', 1_048_572), 'A');
    }
}
