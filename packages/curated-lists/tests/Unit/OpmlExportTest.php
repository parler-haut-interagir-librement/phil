<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Tests\Unit;

use DateTimeImmutable;
use Phil\CuratedLists\CuratedList;
use Phil\CuratedLists\Entry;
use Phil\CuratedLists\Export\OpmlExport;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ItemView;
use Phil\CuratedLists\ListDefinition;
use Phil\CuratedLists\Tests\Unit\Fixture\MapPresenter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(OpmlExport::class)]
final class OpmlExportTest extends TestCase
{
    private OpmlExport $export;

    protected function setUp(): void
    {
        $this->export = new OpmlExport(new MapPresenter([
            'book:dune' => new ItemView('Dune & "Messiah"', 'https://example.com/books/dune?a=1&b=2'),
            'book:solaris' => new ItemView("Solaris <Lem>'s"),
            'book:blank' => new ItemView(''),
        ]));
    }

    private function entry(string $item, string $note = ''): Entry
    {
        $at = new DateTimeImmutable('2026-12-04T10:00:00+00:00');

        return new Entry('01KBQ8Z000000000000000000'.\strlen($item), '01KBQ8Z0000000000000000000', new ItemRef('book', $item), $note, 'ada', $at, $at);
    }

    public function testAListIsAnOpmlDocument(): void
    {
        $created = new DateTimeImmutable('2026-12-01T10:00:00+00:00');
        $updated = new DateTimeImmutable('2026-12-04T10:30:00+00:00');
        $list = new CuratedList('01KBQ8Z0000000000000000000', 'ada', new ListDefinition('Sci-fi & <more>', 'Not exported.'), [], $created, $updated);

        $opml = $this->export->render($list, [$this->entry('dune', "Long.\nWorth it."), $this->entry('gone'), $this->entry('solaris'), $this->entry('blank')]);

        self::assertSame(<<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <opml version="2.0">
              <head>
                <title>Sci-fi &amp; &lt;more&gt;</title>
                <dateModified>Fri, 04 Dec 26 10:30:00 +0000</dateModified>
              </head>
              <body>
                <outline text="Dune &amp; &quot;Messiah&quot;" type="link" url="https://example.com/books/dune?a=1&amp;b=2" _note="Long. Worth it."/>
                <outline text="Solaris &lt;Lem&gt;&apos;s"/>
                <outline text="book:blank"/>
              </body>
            </opml>

            XML, $opml);
    }
}
