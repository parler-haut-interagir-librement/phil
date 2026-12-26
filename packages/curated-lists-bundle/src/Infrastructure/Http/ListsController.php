<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Infrastructure\Http;

use Phil\CuratedLists\CuratedLists;
use Phil\CuratedLists\Exception\ListLimitReached;
use Phil\CuratedListsBundle\Infrastructure\Http\Exception\ChangeRefused;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The lists the member owns, those they curate with others, and the form of a new one.
 */
final readonly class ListsController
{
    public const string ROUTE = 'phil_curated_lists_index';

    public function __construct(
        private CuratedLists $lists,
        private Pages $pages,
        private bool $open,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $member = $this->pages->member();
        $error = null;

        if ($request->isMethod('POST')) {
            $this->pages->guard($request);

            try {
                $list = $this->lists->create($member, ListForm::read($request, $this->open));

                return $this->pages->redirect(ListController::ROUTE, ['list' => $list->id, 'saved' => 1]);
            } catch (ListLimitReached) {
                $error = new ChangeRefused('error.lists_limit', ['%max%' => CuratedLists::MAX_LISTS]);
            } catch (ChangeRefused $refused) {
                $error = $refused;
            }
        }

        return $this->pages->render('index', [
            'lists' => $this->lists->listsOf($member),
            'shared' => $this->lists->listsCuratedBy($member),
            'form' => $error instanceof ChangeRefused ? ListForm::sent($request) : ListForm::blank(),
            'open' => $this->open,
            'deleted' => '1' === $request->query->getString('deleted'),
            'left' => '1' === $request->query->getString('left'),
        ], $error);
    }
}
