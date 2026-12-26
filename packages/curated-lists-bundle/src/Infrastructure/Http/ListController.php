<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Infrastructure\Http;

use Phil\CuratedLists\Access;
use Phil\CuratedLists\CuratedList;
use Phil\CuratedLists\CuratedLists;
use Phil\CuratedLists\Entry;
use Phil\CuratedLists\Exception\InvalidCuratedList;
use Phil\CuratedLists\Exception\ListLimitReached;
use Phil\CuratedLists\Exception\ListNotFound;
use Phil\CuratedLists\Identifier;
use Phil\CuratedListsBundle\Application\Contract\MemberFinderInterface;
use Phil\CuratedListsBundle\Infrastructure\Http\Exception\ChangeRefused;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * One list and its entries, a page at a time, for whoever may see it. Its owner changes it here and invites others
 * to curate it; a collaborator leaves it. An entry is changed on its own page.
 */
final readonly class ListController
{
    public const string ROUTE = 'phil_curated_lists_show';

    public function __construct(
        private CuratedLists $lists,
        private Pages $pages,
        private bool $open,
        private int $perPage,
        private ?MemberFinderInterface $finder = null,
    ) {
    }

    public function __invoke(Request $request, string $list): Response
    {
        $error = null;
        $action = '';

        if ($request->isMethod('POST')) {
            $member = $this->pages->member();
            $this->pages->guard($request);
            $action = $request->request->getString('action');

            try {
                return $this->change($request, $action, $member, $this->pages->visible($member, $list));
            } catch (ListNotFound) {
                throw new NotFoundHttpException('No such list.');
            } catch (ChangeRefused $refused) {
                $error = $refused;
            }
        }

        $viewer = $this->pages->viewer();
        $found = $this->pages->visible($viewer, $list);
        $curator = $found->isCurator($viewer);
        $entries = $this->pages->entries($viewer, $found);
        $pages = (int) ceil(\count($entries) / $this->perPage);
        $page = max(1, min($pages, $request->query->getInt('page')));
        $offset = ($page - 1) * $this->perPage;

        return $this->pages->render('show', [
            'list' => $found,
            'owned' => $found->owner === $viewer,
            'curator' => $curator,
            'owner' => $this->pages->describe([$found->owner], $viewer, $curator)[$found->owner] ?? null,
            'invitations' => $found->owner === $viewer ? $this->pages->describe($found->invited, $viewer, true) : [],
            'collaborators' => $curator ? $this->pages->describe($found->collaborators, $viewer, true) : [],
            'entries' => $this->shown(\array_slice($entries, $offset, $this->perPage), $offset, $viewer, $curator),
            'count' => \count($entries),
            'page' => $page,
            'pages' => $pages,
            'form' => 'update' === $action ? ListForm::sent($request) : $found->definition->toArray(),
            'open' => $this->open,
            'contributes' => $this->open && !$curator && null !== $viewer && Access::Open === $found->definition->access,
            'finder' => $this->finder instanceof MemberFinderInterface,
            'invited' => 'invite' === $action ? $request->request->getString('member') : '',
            'saved' => null !== $viewer && '1' === $request->query->getString('saved'),
            'joined' => $curator && '1' === $request->query->getString('joined'),
        ], $error, $found->isPublic());
    }

    /**
     * @throws ChangeRefused when the form is shown again
     * @throws ListNotFound  when the member may not do this to the list, or it was deleted meanwhile
     */
    private function change(Request $request, string $action, string $member, CuratedList $list): RedirectResponse
    {
        // The library refuses anyone but the owner too; asked first, so that no form tells others what is wrong with it.
        // The owner has no place among the collaborators to leave.
        if (('leave' === $action) === ($list->owner === $member)) {
            throw ListNotFound::for($list->id);
        }

        switch ($action) {
            case 'update':
                $this->lists->update($member, $list->id, ListForm::read($request, $this->open, $list->definition));
                break;
            case 'invite':
                $this->invite($member, $list, trim($request->request->getString('member')));
                break;
            case 'dismiss':
                try {
                    $this->lists->removeCollaborator($member, $list->id, $request->request->getString('member'));
                } catch (InvalidCuratedList) {
                    throw new BadRequestHttpException('No such member.');
                }

                break;
            case 'leave':
                $this->lists->removeCollaborator($member, $list->id, $member);

                return $this->pages->redirect(ListsController::ROUTE, ['left' => 1]);
            case 'delete':
                $this->lists->delete($member, $list->id);

                return $this->pages->redirect(ListsController::ROUTE, ['deleted' => 1]);
            default:
                throw new BadRequestHttpException('No such change.');
        }

        return $this->pages->redirect(self::ROUTE, ['list' => $list->id, 'saved' => 1]);
    }

    /**
     * @throws ChangeRefused
     * @throws ListNotFound
     */
    private function invite(string $owner, CuratedList $list, string $name): void
    {
        $member = $this->found($name, $owner) ?? throw new ChangeRefused('error.member_unknown', [], 'member');

        if ($member === $owner) {
            throw new ChangeRefused('error.member_owner', [], 'member');
        }

        try {
            $this->lists->inviteCollaborator($owner, $list->id, $member);
        } catch (ListLimitReached) {
            throw new ChangeRefused('error.collaborators_limit', ['%max%' => CuratedLists::MAX_COLLABORATORS], 'member');
        }
    }

    private function found(string $name, string $owner): ?string
    {
        if ('' === $name || !mb_check_encoding($name, 'UTF-8') || mb_strlen($name, 'UTF-8') > MemberFinderInterface::MAX_LENGTH) {
            return null;
        }

        $member = $this->finder instanceof MemberFinderInterface ? $this->finder->find($name, $owner) : $name;

        if (null === $member) {
            return null;
        }

        try {
            return $this->pages->knows(Identifier::member($member), $owner) ? $member : null;
        } catch (InvalidCuratedList) {
            return null;
        }
    }

    /**
     * The entries as the viewer may see them. An item the presenter leaves out is left out with its note, but for those
     * who may take it off: they see an entry without a name.
     *
     * @param list<Entry> $entries
     *
     * @return list<array{id: string, place: int, label: ?string, url: ?string, note: string, by: array{id: string, name: string, url: ?string}|null, editable: bool}>
     */
    private function shown(array $entries, int $offset, ?string $viewer, bool $curator): array
    {
        $authors = $curator ? $this->pages->describe(array_map(static fn (Entry $entry): string => $entry->addedBy, $entries), $viewer, true) : [];
        $shown = [];

        foreach ($entries as $index => $entry) {
            $item = $this->pages->show($entry->item);
            $editable = $curator || $entry->addedBy === $viewer;

            if (null === $item && !$editable) {
                continue;
            }

            $shown[] = [
                'id' => $entry->id,
                'place' => $offset + $index + 1,
                'label' => $item['label'] ?? null,
                'url' => $item['url'] ?? null,
                'note' => $entry->note,
                'by' => $authors[$entry->addedBy] ?? null,
                'editable' => $editable,
            ];
        }

        return $shown;
    }
}
