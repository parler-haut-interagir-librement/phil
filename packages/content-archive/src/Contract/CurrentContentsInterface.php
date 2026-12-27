<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Contract;

use Phil\ContentArchive\CurrentContent;

/**
 * The contents of the target site as they are, implemented by the application, for the preview to show what an update
 * changes and to leave alone what would not change. Only what the member who imports may read.
 */
interface CurrentContentsInterface
{
    /**
     * The content, or null when the site has none it may show.
     */
    public function current(string $kind, string $targetId): ?CurrentContent;
}
