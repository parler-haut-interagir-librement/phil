<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Application\Contract;

use Phil\ContentAccess\Viewer;

/**
 * Who views the current request: a member signed in, or an anonymous visitor, with the network address of the request.
 */
interface ViewerProvider
{
    public function current(): Viewer;
}
