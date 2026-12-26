<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Infrastructure\Http;

use Phil\UserLists\Exception\ListNotFound;
use Phil\UserLists\UserLists;
use Phil\UserListsBundle\Application\Contract\ListFeedInterface;
use Phil\UserListsBundle\Application\ListFeedItem;
use Phil\UserListsBundle\Application\ListFeedPage;
use Phil\UserListsBundle\Application\ListFeedQuery;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The feed of a list: what its members published, read through the application's `ListFeedInterface`; 404 without one.
 */
final readonly class ListFeedController
{
    public const string ROUTE = 'phil_user_lists_feed';

    public function __construct(
        private UserLists $lists,
        private Pages $pages,
        private int $perPage,
        private ?ListFeedInterface $feed = null,
    ) {
    }

    public function __invoke(Request $request, string $list): Response
    {
        if (!$this->feed instanceof ListFeedInterface) {
            throw new NotFoundHttpException('The lists have no feed here.');
        }

        $viewer = $this->pages->viewer();
        $found = $this->pages->visible($viewer, $list);

        try {
            $members = $this->lists->members($viewer, $found->id);
        } catch (ListNotFound) {
            throw new NotFoundHttpException('No such list.');
        }

        $after = $this->cursor($request);
        $page = [] === $members ? new ListFeedPage() : $this->feed->page(new ListFeedQuery($viewer, $found, $members, $after, $this->perPage));
        $owned = $found->owner === $viewer;
        $items = \array_slice($page->items, 0, $this->perPage);
        $authors = array_column($this->pages->describe(array_values(array_unique(array_map(static fn (ListFeedItem $item): string => $item->author, $items))), $viewer, $owned), null, 'id');

        return $this->pages->render('feed', [
            'list' => $found,
            'owned' => $owned,
            // An author the directory hides from the reader would say who is on the list.
            'items' => array_filter($items, static fn (ListFeedItem $item): bool => isset($authors[$item->author])),
            'authors' => $authors,
            'after' => $after,
            'next' => $page->next,
        ]);
    }

    private function cursor(Request $request): ?string
    {
        $after = $request->query->getString('after');

        if ('' === $after) {
            return null;
        }

        return ListFeedQuery::takes($after) ? $after : throw new BadRequestHttpException('No such page of the feed.');
    }
}
