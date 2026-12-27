<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Application\Contract;

use Phil\Resource\ResourceReference;

/**
 * What the pages say of a planned content.
 */
interface ContentLibrary
{
    /**
     * The title of the content, or null when it does not exist or is of a kind this library does not know.
     */
    public function title(ResourceReference $content): ?string;

    /**
     * Where the content is edited: a path of the site, or an `http(s)` address; null for no link.
     */
    public function address(ResourceReference $content): ?string;
}
