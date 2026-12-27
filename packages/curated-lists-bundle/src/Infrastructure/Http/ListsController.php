<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Infrastructure\Http;

use Phil\CuratedLists\CuratedList;
use Phil\CuratedLists\CuratedLists;
use Phil\CuratedLists\Exception\InvalidCuratedList;
use Phil\CuratedLists\Exception\ListLimitReached;
use Phil\CuratedLists\Exception\ListNotFound;
use Phil\CuratedListsBundle\Infrastructure\Http\Exception\ChangeRefused;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * The lists the member owns, those they curate with others, the invitations they answer, and the form of a new one.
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
        $action = $request->request->getString('action');

        if ($request->isMethod('POST')) {
            $this->pages->guard($request);

            try {
                if ('' !== $action) {
                    return $this->answer($action, $member, $request->request->getString('list'));
                }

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
            'invitations' => $this->invitations($member),
            'form' => $error instanceof ChangeRefused && '' === $action ? ListForm::sent($request) : ListForm::blank(),
            'open' => $this->open,
            'deleted' => '1' === $request->query->getString('deleted'),
            'left' => '1' === $request->query->getString('left'),
            'declined' => '1' === $request->query->getString('declined'),
        ], $error);
    }

    /**
     * @throws ChangeRefused when there is no such invitation any more
     */
    private function answer(string $action, string $member, string $list): RedirectResponse
    {
        try {
            switch ($action) {
                case 'accept':
                    return $this->pages->redirect(ListController::ROUTE, ['list' => $this->lists->acceptInvitation($member, $list)->id, 'joined' => 1]);
                case 'decline':
                    // Already gone or declined twice, the member has what they asked for.
                    $this->lists->declineInvitation($member, $list);

                    return $this->pages->redirect(self::ROUTE, ['declined' => 1]);
                default:
                    throw new BadRequestHttpException('No such change.');
            }
        } catch (InvalidCuratedList|ListNotFound) {
            throw new ChangeRefused('error.invitation_gone');
        }
    }

    /**
     * The lists the member is invited to, each with its owner, or null when the directory hides them.
     *
     * @return list<array{list: CuratedList, owner: array{id: string, name: string, url: ?string}|null}>
     */
    private function invitations(string $member): array
    {
        $lists = $this->lists->invitationsOf($member);
        $owners = $this->pages->describe(array_map(static fn (CuratedList $list): string => $list->owner, $lists), $member, false);

        return array_map(static fn (CuratedList $list): array => ['list' => $list, 'owner' => $owners[$list->owner] ?? null], $lists);
    }
}
