<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Infrastructure\Http;

use Phil\CuratedLists\CuratedLists;
use Phil\CuratedLists\Entry;
use Phil\CuratedLists\Exception\ContributionRefused;
use Phil\CuratedLists\Exception\EntryNotFound;
use Phil\CuratedLists\Exception\InvalidCuratedList;
use Phil\CuratedLists\Exception\ListNotFound;
use Phil\CuratedListsBundle\Infrastructure\Http\Exception\ChangeRefused;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * One entry, for those who may change it: its note, its removal and, for the curators of the list, its place.
 */
final readonly class EntryController
{
    public const string ROUTE = 'phil_curated_lists_entry';

    public function __construct(
        private CuratedLists $lists,
        private Pages $pages,
        private int $perPage,
    ) {
    }

    public function __invoke(Request $request, string $list, string $entry): Response
    {
        $member = $this->pages->member();
        $found = $this->pages->visible($member, $list);
        $curator = $found->isCurator($member);
        $entries = $this->pages->entries($member, $found);
        $index = array_find_key($entries, static fn (Entry $each): bool => $each->id === $entry);

        if (null === $index || (!$curator && $entries[$index]->addedBy !== $member)) {
            throw new NotFoundHttpException('No such entry.');
        }

        $current = $entries[$index];
        $place = $index + 1;
        $error = null;
        $action = '';

        if ($request->isMethod('POST')) {
            $this->pages->guard($request);
            $action = $request->request->getString('action');

            try {
                $place = $this->change($request, $action, $member, $current, $place, \count($entries));

                return $this->pages->redirect(ListController::ROUTE, ['list' => $found->id, 'page' => intdiv($place - 1, $this->perPage) + 1, 'saved' => 1]);
            } catch (ListNotFound|EntryNotFound|ContributionRefused) {
                throw new NotFoundHttpException('No such entry.');
            } catch (ChangeRefused $refused) {
                $error = $refused;
            }
        }

        return $this->pages->render('entry', [
            'list' => $found,
            'curator' => $curator,
            'entry' => $current,
            'item' => $this->pages->show($current->item),
            'note' => 'annotate' === $action ? $request->request->getString('note') : $current->note,
            'place' => 'move' === $action ? $request->request->getString('place') : $place,
            'count' => \count($entries),
        ], $error);
    }

    /**
     * @return int the place whose page the member goes back to
     *
     * @throws ChangeRefused
     * @throws ListNotFound
     * @throws EntryNotFound
     * @throws ContributionRefused
     */
    private function change(Request $request, string $action, string $member, Entry $entry, int $place, int $count): int
    {
        switch ($action) {
            case 'annotate':
                try {
                    $this->lists->annotate($member, $entry->list, $entry->id, $request->request->getString('note'));
                } catch (InvalidCuratedList) {
                    throw new ChangeRefused('error.note', ['%max%' => Entry::MAX_NOTE_LENGTH], 'note');
                }

                return $place;
            case 'move':
                $to = filter_var($request->request->getString('place'), \FILTER_VALIDATE_INT);

                try {
                    // No place is 0: what is not a number is refused with the places out of the list.
                    $this->lists->move($member, $entry->list, $entry->id, (int) $to);
                } catch (InvalidCuratedList) {
                    throw new ChangeRefused('error.place', ['%max%' => $count], 'place');
                }

                return (int) $to;
            case 'remove':
                $this->lists->remove($member, $entry->list, $entry->id);

                return $place;
            default:
                throw new BadRequestHttpException('No such change.');
        }
    }
}
