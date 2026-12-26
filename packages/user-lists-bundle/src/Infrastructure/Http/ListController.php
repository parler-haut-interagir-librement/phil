<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Infrastructure\Http;

use Phil\UserLists\Exception\InvalidUserList;
use Phil\UserLists\Exception\ListNotFound;
use Phil\UserLists\UserList;
use Phil\UserLists\UserLists;
use Phil\UserListsBundle\Infrastructure\Http\Exception\ChangeRefused;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * One list and its members, a page at a time: for its owner, who changes it here, and for anyone when it is shared.
 */
final readonly class ListController
{
    public const string ROUTE = 'phil_user_lists_show';

    public function __construct(
        private UserLists $lists,
        private Pages $pages,
        private bool $feed,
        private bool $csv,
        private int $perPage,
    ) {
    }

    public function __invoke(Request $request, string $list): Response
    {
        $error = null;

        if ($request->isMethod('POST')) {
            $member = $this->pages->member();
            $this->pages->guard($request);

            try {
                return $this->change($request, $member, $this->pages->own($member, $list));
            } catch (ListNotFound) {
                // Deleted meanwhile: reading it again, below, answers 404.
            } catch (ChangeRefused $refused) {
                $error = $refused;
            }
        }

        $viewer = $this->pages->viewer();
        $found = $this->pages->visible($viewer, $list);
        $owned = $found->owner === $viewer;
        $members = $this->members($viewer, $found);
        $pages = (int) ceil(\count($members) / $this->perPage);
        $page = max(1, min($pages, $request->query->getInt('page')));

        return $this->pages->render('show', [
            'list' => $found,
            'owned' => $owned,
            'owner' => $this->pages->describe([$found->owner], $viewer, $owned)[0] ?? null,
            'members' => $this->pages->describe(\array_slice($members, ($page - 1) * $this->perPage, $this->perPage), $viewer, $owned),
            'count' => \count($members),
            'page' => $page,
            'pages' => $pages,
            'form' => $error instanceof ChangeRefused ? ListForm::sent($request) : $found->definition->toArray(),
            'feed' => $this->feed,
            'csv' => $this->csv,
            'saved' => $owned && '1' === $request->query->getString('saved'),
        ], $error);
    }

    /**
     * @throws ChangeRefused when the form is shown again
     * @throws ListNotFound  when the list was deleted meanwhile
     */
    private function change(Request $request, string $member, UserList $list): RedirectResponse
    {
        switch ($request->request->getString('action')) {
            case 'update':
                $this->lists->update($member, $list->id, ListForm::read($request, $this->feed, $list->definition));

                return $this->pages->redirect(self::ROUTE, ['list' => $list->id, 'saved' => 1]);
            case 'remove':
                try {
                    $this->lists->remove($member, $list->id, $request->request->getString('member'));
                } catch (InvalidUserList) {
                    throw new BadRequestHttpException('No such member.');
                }

                return $this->pages->redirect(self::ROUTE, ['list' => $list->id, 'page' => max(1, $request->query->getInt('page')), 'saved' => 1]);
            case 'delete':
                $this->lists->delete($member, $list->id);

                return $this->pages->redirect(ListsController::ROUTE, ['deleted' => 1]);
            default:
                throw new BadRequestHttpException('No such change.');
        }
    }

    /**
     * @return list<string>
     */
    private function members(?string $viewer, UserList $list): array
    {
        try {
            return $this->lists->members($viewer, $list->id);
        } catch (ListNotFound) {
            throw new NotFoundHttpException('No such list.');
        }
    }
}
