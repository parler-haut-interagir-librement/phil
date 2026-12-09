<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Tests\Unit;

use DateTimeImmutable;
use Phil\CuratedLists\CuratedList;
use Phil\CuratedLists\Entry;
use Phil\CuratedLists\Export\MarkdownExport;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ItemView;
use Phil\CuratedLists\ListDefinition;
use Phil\CuratedLists\Tests\Unit\Fixture\MapPresenter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MarkdownExport::class)]
final class MarkdownExportTest extends TestCase
{
    private MarkdownExport $export;

    protected function setUp(): void
    {
        $this->export = new MarkdownExport(new MapPresenter([
            'book:dune' => new ItemView('Dune', 'https://example.com/books/dune'),
            'book:solaris' => new ItemView('Solaris'),
            'book:x' => new ItemView('[Click](javascript:alert(1)) <b>*bold*</b> & `code` # | ~ ! _ {} + - . \\'),
            'book:blank' => new ItemView(" \n "),
        ]));
    }

    private function list(string $description = '', bool $ranked = false): CuratedList
    {
        $at = new DateTimeImmutable('2026-12-04T10:00:00+00:00');

        return new CuratedList('01KBQ8Z0000000000000000000', 'ada', new ListDefinition('Science fiction', $description, ranked: $ranked), [], $at, $at);
    }

    private function entry(string $item, string $note = ''): Entry
    {
        $at = new DateTimeImmutable('2026-12-04T10:00:00+00:00');

        return new Entry('01KBQ8Z000000000000000000'.\strlen($item), '01KBQ8Z0000000000000000000', new ItemRef('book', $item), $note, 'ada', $at, $at);
    }

    public function testAnUnrankedListIsBulleted(): void
    {
        self::assertSame(
            "# Science fiction\n\nTwo books\\.\n\nRead them in winter\\.\n\n- [Dune](<https://example.com/books/dune>) — Long\\. Worth it\\.\n- Solaris\n",
            $this->export->render($this->list("Two books.\n\n  Read them in winter.  "), [$this->entry('dune', "Long.\nWorth it."), $this->entry('solaris')]),
        );
    }

    public function testARankedListIsNumberedAndAnItemNotShownIsLeftOut(): void
    {
        self::assertSame(
            "# Science fiction\n\n1. Solaris\n2. [Dune](<https://example.com/books/dune>)\n",
            $this->export->render($this->list(ranked: true), [$this->entry('solaris'), $this->entry('gone'), $this->entry('dune')]),
        );
    }

    public function testAnEmptyListIsItsTitle(): void
    {
        self::assertSame("# Science fiction\n", $this->export->render($this->list(), []));
    }

    public function testAnItemWithoutALabelIsNamedByItsKey(): void
    {
        self::assertSame("# Science fiction\n\n- book:blank\n", $this->export->render($this->list(), [$this->entry('blank')]));
    }

    public function testEveryTextIsEscaped(): void
    {
        self::assertSame(
            "# Science fiction\n\n- \\[Click\\]\\(javascript:alert\\(1\\)\\) \\<b\\>\\*bold\\*\\</b\\> \\& \\`code\\` \\# \\| \\~ \\! \\_ \\{\\} \\+ \\- \\. \\\\ — \\<img src=x\\>\n",
            $this->export->render($this->list(), [$this->entry('x', '<img src=x>')]),
        );
    }
}
