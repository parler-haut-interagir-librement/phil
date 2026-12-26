<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Infrastructure\Http;

use Phil\UserLists\Exception\InvalidUserList;
use Phil\UserLists\Exception\ListLimitReached;
use Phil\UserLists\Exception\ListNotFound;
use Phil\UserLists\Exception\MemberRefused;
use Phil\UserLists\Identifier;
use Phil\UserLists\ListDefinition;
use Phil\UserLists\UserList;
use Phil\UserLists\UserLists;
use Phil\UserListsBundle\Application\ListChoices;
use Phil\UserListsBundle\Infrastructure\Http\Exception\ChangeRefused;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * "Add to lists", linked from a member's profile: a box for each of the viewer's lists, ticked when the member is on
 * it, and the title of a new list to put them on.
 */
final readonly class AddToListsController
{
    public const string ROUTE = 'phil_user_lists_add';

    public function __construct(
        private UserLists $lists,
        private ListChoices $choices,
        private Pages $pages,
    ) {
    }

    public function __invoke(Request $request, string $member): Response
    {
        $owner = $this->pages->member();

        if (!$this->mayBeListed($owner, $member)) {
            throw new NotFoundHttpException('No such member.');
        }

        $error = null;

        if ($request->isMethod('POST')) {
            $this->pages->guard($request);

            try {
                $this->change($request, $owner, $member);

                return $this->pages->redirect(self::ROUTE, ['member' => $member, 'saved' => 1]);
            } catch (ChangeRefused $refused) {
                $error = $refused;
            }
        }

        $on = $this->ids($this->lists->listsContaining($owner, $member));

        return $this->pages->render('add', [
            'member' => $this->pages->describe([$member], $owner)[0] ?? null,
            'lists' => $this->lists->listsOf($owner),
            'counts' => $this->lists->memberCounts($owner),
            'before' => $on,
            'ticked' => $error instanceof ChangeRefused ? $this->sent($request, 'lists') : $on,
            'title' => $request->request->getString('new_title'),
            'saved' => '1' === $request->query->getString('saved'),
        ], $error);
    }

    /**
     * @throws ChangeRefused
     */
    private function change(Request $request, string $owner, string $member): void
    {
        $own = $this->ids($this->lists->listsOf($owner));
        $ticked = $this->sent($request, 'lists');
        $title = $request->request->getString('new_title');
        $new = '' === trim($title) ? null : ListForm::title($title, 'new_title');

        if ([] !== array_diff($ticked, $own)) {
            throw new ChangeRefused('error.gone');
        }

        if ($new instanceof ListDefinition && \count($own) >= UserLists::MAX_LISTS) {
            throw new ChangeRefused('error.lists_limit', ['%max%' => UserLists::MAX_LISTS], 'new_title');
        }

        try {
            $this->choices->choose($owner, $member, $this->sent($request, 'before'), $ticked, $new);
        } catch (MemberRefused) {
            throw new ChangeRefused('error.member_refused');
        } catch (ListLimitReached) {
            // Lists made meanwhile, from another page, may have taken the last place.
            if ($new instanceof ListDefinition && \count($this->lists->listsOf($owner)) >= UserLists::MAX_LISTS) {
                throw new ChangeRefused('error.lists_limit', ['%max%' => UserLists::MAX_LISTS], 'new_title');
            }

            throw new ChangeRefused('error.members_limit', ['%max%' => UserLists::MAX_MEMBERS]);
        } catch (ListNotFound) {
            throw new ChangeRefused('error.gone');
        }
    }

    private function mayBeListed(string $owner, string $member): bool
    {
        try {
            return Identifier::member($member) !== $owner && $this->pages->knows($member, $owner);
        } catch (InvalidUserList) {
            return false;
        }
    }

    /**
     * The identifiers of lists a field sends, those no list can have left out.
     *
     * @return list<string>
     */
    private function sent(Request $request, string $field): array
    {
        $sent = [];

        foreach (\array_slice($request->request->all($field), 0, UserLists::MAX_LISTS) as $id) {
            if (\is_string($id) && 1 === preg_match('/^[0-9A-Z]{26}$/D', $id)) {
                $sent[] = $id;
            }
        }

        return $sent;
    }

    /**
     * @param list<UserList> $lists
     *
     * @return list<string>
     */
    private function ids(array $lists): array
    {
        return array_map(static fn (UserList $list): string => $list->id, $lists);
    }
}
