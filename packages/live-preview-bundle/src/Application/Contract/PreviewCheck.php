<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Application\Contract;

use Phil\LivePreviewBundle\Application\CheckResult;
use Phil\LivePreviewBundle\Application\PreviewPage;
use Phil\LivePreviewBundle\Application\PreviewRequest;

/**
 * Something verified in each page previewed, its results listed in the panel. A service that implements this interface
 * is registered on its own.
 */
interface PreviewCheck
{
    /**
     * @return iterable<CheckResult> what was found, its messages in the locale of the request
     */
    public function check(PreviewPage $page, PreviewRequest $request): iterable;
}
