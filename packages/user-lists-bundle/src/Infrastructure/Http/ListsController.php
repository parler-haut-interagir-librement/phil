<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Infrastructure\Http;

use Phil\UserLists\Exception\ListLimitReached;
use Phil\UserLists\UserLists;
use Phil\UserListsBundle\Infrastructure\Http\Exception\ChangeRefused;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The member's lists, with how many members each holds, and the form of a new one.
 */
final readonly class ListsController
{
    public const string ROUTE = 'phil_user_lists_index';

    public function __construct(
        private UserLists $lists,
        private Pages $pages,
        private bool $feed,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $member = $this->pages->member();
        $error = null;

        if ($request->isMethod('POST')) {
            $this->pages->guard($request);

            try {
                $list = $this->lists->create($member, ListForm::read($request, $this->feed));

                return $this->pages->redirect(ListController::ROUTE, ['list' => $list->id, 'saved' => 1]);
            } catch (ListLimitReached) {
                $error = new ChangeRefused('error.lists_limit', ['%max%' => UserLists::MAX_LISTS]);
            } catch (ChangeRefused $refused) {
                $error = $refused;
            }
        }

        return $this->pages->render('index', [
            'lists' => $this->lists->listsOf($member),
            'counts' => $this->lists->memberCounts($member),
            'form' => $error instanceof ChangeRefused ? ListForm::sent($request) : ListForm::blank(),
            'feed' => $this->feed,
            'deleted' => '1' === $request->query->getString('deleted'),
        ], $error);
    }
}
