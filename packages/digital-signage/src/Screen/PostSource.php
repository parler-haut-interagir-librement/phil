<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Screen;

use DateTimeImmutable;
use Phil\DigitalSignage\Coverage\Post;

/**
 * The posts of the event, implemented by the application: from phil/shifts through RosterPosts, or from its own records.
 */
interface PostSource
{
    /**
     * @return iterable<Post> at least the posts that overlap the window from $from to $until
     */
    public function posts(DateTimeImmutable $from, DateTimeImmutable $until): iterable;
}
