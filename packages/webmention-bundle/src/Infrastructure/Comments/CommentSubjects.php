<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Infrastructure\Comments;

use Phil\Resource\ResourceReference;
use Phil\Url\Url;

/**
 * The application's answer to "which resource is this page?", so that a reply received on a page joins the comments
 * of its resource in phil/comments-bundle; null for a page whose replies stay mentions only.
 */
interface CommentSubjects
{
    public function subjectOf(Url $target): ?ResourceReference;
}
