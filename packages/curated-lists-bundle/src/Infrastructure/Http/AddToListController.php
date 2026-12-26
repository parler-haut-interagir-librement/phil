<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Infrastructure\Http;

use Phil\CuratedLists\CuratedList;
use Phil\CuratedLists\CuratedLists;
use Phil\CuratedLists\Entry;
use Phil\CuratedLists\Exception\CuratedListsExceptionInterface;
use Phil\CuratedLists\Exception\InvalidCuratedList;
use Phil\CuratedLists\Exception\ListLimitReached;
use Phil\CuratedLists\Exception\ListNotFound;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ListDefinition;
use Phil\CuratedListsBundle\Application\ListAdditions;
use Phil\CuratedListsBundle\Infrastructure\Http\Exception\ChangeRefused;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Add to a list", linked from an item's page: a box for each list the member curates that lacks it, the address of
 * someone's open list, the title of a new list, and the note that goes with the item.
 */
final readonly class AddToListController
{
    public const string ROUTE = 'phil_curated_lists_add';

    /** The most lists the page offers: every list the member owns, then as many of those they curate with others. */
    public const int MAX_LISTS = 2 * CuratedLists::MAX_LISTS;

    private const string LIST_ADDRESS = '~(?:^|/)([0-7][0-9A-HJKMNP-TV-Z]{25})(?:$|[/?#])~D';

    public function __construct(
        private CuratedLists $lists,
        private ListAdditions $additions,
        private Pages $pages,
        private bool $open,
    ) {
    }

    public function __invoke(Request $request, string $type, string $item): Response
    {
        $member = $this->pages->member();
        [$ref, $shown] = $this->pages->item($type, $item);
        $curated = $this->curated($member);
        $error = null;

        if ($request->isMethod('POST')) {
            $this->pages->guard($request);

            try {
                $this->change($request, $member, $ref, $curated);

                return $this->pages->redirect(self::ROUTE, ['type' => $ref->type, 'item' => $ref->id, 'saved' => 1]);
            } catch (ChangeRefused $refused) {
                $error = $refused;
            }
        }

        $on = $this->on($member, $ref, $curated);

        return $this->pages->render('add', [
            'item' => $shown,
            'lists' => array_diff_key($curated, $on),
            'on' => $on,
            'open' => $this->open,
            'ticked' => $this->ticked($request),
            'note' => $request->request->getString('note'),
            'address' => $request->request->getString('open_list'),
            'title' => $request->request->getString('new_title'),
            'saved' => '1' === $request->query->getString('saved'),
        ], $error);
    }

    /**
     * @param array<string, CuratedList> $curated
     *
     * @throws ChangeRefused
     */
    private function change(Request $request, string $member, ItemRef $item, array $curated): void
    {
        $lists = $this->ticked($request);
        $note = $request->request->getString('note');
        $title = $request->request->getString('new_title');
        $new = '' === trim($title) ? null : ListForm::title($title, 'new_title');
        $address = $this->open ? trim($request->request->getString('open_list')) : '';
        $open = '' === $address ? null : $this->addressed($address, $member);

        if ([] !== array_diff($lists, array_keys($curated))) {
            throw new ChangeRefused('error.gone');
        }

        if ([] === $lists && !$new instanceof ListDefinition && !$open instanceof CuratedList) {
            throw new ChangeRefused('error.nothing');
        }

        if ($new instanceof ListDefinition && \count($this->lists->listsOf($member)) >= CuratedLists::MAX_LISTS) {
            throw new ChangeRefused('error.lists_limit', ['%max%' => CuratedLists::MAX_LISTS], 'new_title');
        }

        // One reason at a time: the page shown again lists what was added, and keeps the other fields as they were sent.
        $this->put($member, $item, $note, $lists, $curated);

        if ($open instanceof CuratedList && !\in_array($open->id, $lists, true)) {
            $this->put($member, $item, $note, [$open->id], [$open->id => $open], 'open_list');
        }

        if (!$new instanceof ListDefinition) {
            return;
        }

        try {
            $this->additions->start($member, $item, $note, $new);
        } catch (ListLimitReached) {
            throw new ChangeRefused('error.lists_limit', ['%max%' => CuratedLists::MAX_LISTS], 'new_title');
        } catch (CuratedListsExceptionInterface) {
            throw new ChangeRefused('error.gone');
        }
    }

    /**
     * @param list<string>               $lists
     * @param array<string, CuratedList> $known the lists by identifier
     *
     * @throws ChangeRefused
     */
    private function put(string $member, ItemRef $item, string $note, array $lists, array $known, ?string $field = null): void
    {
        try {
            $refused = $this->additions->add($member, $item, $note, $lists);
        } catch (InvalidCuratedList) {
            throw new ChangeRefused('error.note', ['%max%' => Entry::MAX_NOTE_LENGTH], 'note');
        }

        $list = array_key_first($refused);

        if (null !== $list) {
            throw $this->refusal($refused[$list], $known[$list] ?? null, $field);
        }
    }

    private function refusal(CuratedListsExceptionInterface $reason, ?CuratedList $list, ?string $field): ChangeRefused
    {
        if ($reason instanceof ListNotFound || !$list instanceof CuratedList) {
            return new ChangeRefused('error.gone', [], $field);
        }

        $title = ['%title%' => $list->definition->title];

        return match (true) {
            $reason instanceof ListLimitReached => new ChangeRefused('error.entries_limit', $title + ['%max%' => CuratedLists::MAX_ENTRIES], $field),
            // The note was checked first: what is left to refuse is an item on the list already.
            $reason instanceof InvalidCuratedList => new ChangeRefused('error.already', $title, $field),
            default => new ChangeRefused('error.refused', $title, $field),
        };
    }

    /**
     * The list an address of its page, or its identifier alone, points to; no address is ever followed.
     *
     * @throws ChangeRefused
     */
    private function addressed(string $address, string $member): CuratedList
    {
        if (\strlen($address) <= 2048 && 1 === preg_match(self::LIST_ADDRESS, $address, $matches)) {
            try {
                return $this->lists->get($member, $matches[1]);
            } catch (ListNotFound) {
                // Answered as an address that is no list's: a private list is never told.
            }
        }

        throw new ChangeRefused('error.open_list', [], 'open_list');
    }

    /**
     * @return array<string, CuratedList> by identifier
     */
    private function curated(string $member): array
    {
        $curated = [];

        foreach ([...$this->lists->listsOf($member), ...$this->lists->listsCuratedBy($member)] as $list) {
            $curated[$list->id] = $list;
        }

        return \array_slice($curated, 0, self::MAX_LISTS, true);
    }

    /**
     * Those of the member's lists that hold the item, with its entry.
     *
     * @param array<string, CuratedList> $curated
     *
     * @return array<string, array{list: CuratedList, entry: string}>
     */
    private function on(string $member, ItemRef $item, array $curated): array
    {
        $on = [];

        foreach ($this->lists->listsContaining($member, $item) as $list) {
            if (!isset($curated[$list->id])) {
                continue;
            }

            try {
                $entry = $this->lists->entryOf($member, $list->id, $item);
            } catch (ListNotFound) {
                continue;
            }

            if ($entry instanceof Entry) {
                $on[$list->id] = ['list' => $list, 'entry' => $entry->id];
            }
        }

        return $on;
    }

    /**
     * The identifiers the boxes send, those no list can have left out.
     *
     * @return list<string>
     */
    private function ticked(Request $request): array
    {
        $ticked = [];

        foreach ($request->request->all('lists') as $id) {
            if (\is_string($id) && 1 === preg_match('/^[0-9A-Z]{26}$/D', $id) && !\in_array($id, $ticked, true)) {
                $ticked[] = $id;
            }
        }

        return $ticked;
    }
}
