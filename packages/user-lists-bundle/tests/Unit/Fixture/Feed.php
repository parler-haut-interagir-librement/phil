<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Tests\Unit\Fixture;

use Override;
use Phil\UserListsBundle\Application\Contract\ListFeedInterface;
use Phil\UserListsBundle\Application\ListFeedPage;
use Phil\UserListsBundle\Application\ListFeedQuery;

/**
 * A feed that answers with the page it was given, and keeps what it was asked.
 */
final class Feed implements ListFeedInterface
{
    /** @var list<ListFeedQuery> */
    public array $asked = [];

    public function __construct(
        public ListFeedPage $page = new ListFeedPage(),
    ) {
    }

    #[Override]
    public function page(ListFeedQuery $query): ListFeedPage
    {
        $this->asked[] = $query;

        return $this->page;
    }
}
