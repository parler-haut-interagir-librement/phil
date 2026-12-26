<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Application;

use Phil\CuratedLists\CuratedLists;
use Phil\CuratedLists\Entry;
use Phil\CuratedLists\Exception\CuratedListsExceptionInterface;
use Phil\CuratedLists\Exception\InvalidCuratedList;
use Phil\CuratedLists\Exception\ListLimitReached;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ListDefinition;

/**
 * One item put on several lists at once, under the same note: the page "Add to a list".
 */
final readonly class ListAdditions
{
    public function __construct(
        private CuratedLists $lists,
    ) {
    }

    /**
     * Tries every list, and gives back what refused the item, by list: the additions already made stay.
     *
     * @param list<string> $lists
     *
     * @return array<string, CuratedListsExceptionInterface>
     *
     * @throws InvalidCuratedList when the note is refused: the item is then on none of them
     */
    public function add(string $member, ItemRef $item, string $note, array $lists): array
    {
        $note = Entry::note($note);
        $refused = [];

        foreach ($lists as $list) {
            try {
                $this->lists->add($member, $list, $item, $note);
            } catch (CuratedListsExceptionInterface $exception) {
                $refused[$list] = $exception;
            }
        }

        return $refused;
    }

    /**
     * Makes a list that starts with the item; it is not kept without it.
     *
     * @throws ListLimitReached               when the member owns as many lists as they may
     * @throws CuratedListsExceptionInterface when the note is refused
     */
    public function start(string $member, ItemRef $item, string $note, ListDefinition $definition): void
    {
        $note = Entry::note($note);
        $list = $this->lists->create($member, $definition);

        try {
            $this->lists->add($member, $list->id, $item, $note);
        } catch (CuratedListsExceptionInterface $curatedListsException) {
            $this->lists->delete($member, $list->id);

            throw $curatedListsException;
        }
    }
}
