<?php

declare(strict_types=1);

namespace Phil\ReactionsBundle\Application\Contract;

use Phil\Resource\ResourceReference;

/**
 * The author of a content, by the same stable identifier as the members who react; `null` for a content without one.
 */
interface ContentAuthors
{
    public function authorOf(ResourceReference $content): ?string;
}
