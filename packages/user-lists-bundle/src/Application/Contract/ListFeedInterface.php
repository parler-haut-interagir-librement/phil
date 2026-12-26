<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Application\Contract;

use Phil\UserListsBundle\Application\ListFeedPage;
use Phil\UserListsBundle\Application\ListFeedQuery;

/**
 * What the members of a list published, read from the application's own content, latest first.
 *
 * The bundle knows who is on the list, the application who may read what: leave out what the viewer may not see, and
 * what their blocks and mutes hide. Read the replies as `$query->list->definition->repliesPolicy` asks.
 */
interface ListFeedInterface
{
    public function page(ListFeedQuery $query): ListFeedPage;
}
