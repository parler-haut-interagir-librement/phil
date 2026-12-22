<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Tests\Benchmark;

use Phil\Bench\Attribute\Groups;
use Phil\CuratedLists\Access;
use Phil\CuratedLists\Contract\ItemPresenterInterface;
use Phil\CuratedLists\CuratedList;
use Phil\CuratedLists\CuratedLists;
use Phil\CuratedLists\Export\MarkdownExport;
use Phil\CuratedLists\Export\OpmlExport;
use Phil\CuratedLists\InMemoryCuratedListsStore;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ItemView;
use Phil\CuratedLists\ListDefinition;
use Symfony\Component\Clock\MockClock;

/**
 * What a list's pages ask most, over the in-memory store, so that the library's own work shows: a full list of 1 000
 * entries read, an entry moved from the bottom to the top of it, the lists among two hundred that hold an item, and
 * the full list exported as Markdown and as OPML.
 */
#[Groups('curated-lists')]
final readonly class CuratedListsBench
{
    private CuratedLists $lists;

    private CuratedList $full;

    private MarkdownExport $markdown;

    private OpmlExport $opml;

    public function __construct()
    {
        $this->lists = new CuratedLists(new InMemoryCuratedListsStore(), new MockClock('2026-12-04 10:00:00'));
        $this->full = $this->lists->create('owner', new ListDefinition('Full', 'Every game of the year.', Access::Closed, true));

        for ($i = 1; $i <= CuratedLists::MAX_ENTRIES; ++$i) {
            $this->lists->add('owner', $this->full->id, new ItemRef('game', (string) $i), 'Game '.$i.', played twice.');
        }

        // 199 more lists, each holding ten games of the full one.
        for ($list = 1; $list < CuratedLists::MAX_LISTS; ++$list) {
            $id = $this->lists->create('owner', new ListDefinition('List '.$list, access: Access::Open))->id;

            for ($i = 1; $i <= 10; ++$i) {
                $this->lists->add('owner', $id, new ItemRef('game', (string) (($list * 10 + $i) % 1000 + 1)));
            }
        }

        $presenter = new class implements ItemPresenterInterface {
            public function present(ItemRef $item): ItemView
            {
                return new ItemView('Game #'.$item->id.' [deluxe]', 'https://example.com/games/'.$item->id);
            }
        };
        $this->markdown = new MarkdownExport($presenter);
        $this->opml = new OpmlExport($presenter);
    }

    public function benchReadAFullList(): void
    {
        $this->lists->entries(null, $this->full->id);
    }

    public function benchMoveTheLastEntryFirst(): void
    {
        $entries = $this->lists->entries('owner', $this->full->id);
        $this->lists->move('owner', $this->full->id, $entries[\count($entries) - 1]->id, 1);
    }

    public function benchListsContainingAnItem(): void
    {
        $this->lists->listsContaining(null, new ItemRef('game', '500'));
    }

    public function benchExportAFullListAsMarkdown(): void
    {
        $this->markdown->render($this->full, $this->lists->entries(null, $this->full->id));
    }

    public function benchExportAFullListAsOpml(): void
    {
        $this->opml->render($this->full, $this->lists->entries(null, $this->full->id));
    }
}
