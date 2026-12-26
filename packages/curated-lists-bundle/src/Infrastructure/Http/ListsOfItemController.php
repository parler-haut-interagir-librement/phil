<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Infrastructure\Http;

use Phil\CuratedLists\CuratedList;
use Phil\CuratedLists\CuratedLists;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * "In these lists": the lists that hold an item and that the viewer may see, a page at a time, the newest first.
 */
final readonly class ListsOfItemController
{
    public const string ROUTE = 'phil_curated_lists_item';

    public function __construct(
        private CuratedLists $lists,
        private Pages $pages,
        private int $perPage,
    ) {
    }

    public function __invoke(Request $request, string $type, string $item): Response
    {
        $viewer = $this->pages->viewer();
        [$ref, $shown] = $this->pages->item($type, $item);
        $lists = array_reverse($this->lists->listsContaining($viewer, $ref));
        $pages = (int) ceil(\count($lists) / $this->perPage);
        $page = max(1, min($pages, $request->query->getInt('page')));
        $some = \array_slice($lists, ($page - 1) * $this->perPage, $this->perPage);

        return $this->pages->render('item', [
            'item' => $shown,
            'lists' => $some,
            'owners' => $this->pages->describe(array_map(static fn (CuratedList $list): string => $list->owner, $some), $viewer, false),
            'member' => null !== $viewer,
            'page' => $page,
            'pages' => $pages,
        ]);
    }
}
