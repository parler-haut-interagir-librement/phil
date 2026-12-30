<?php

declare(strict_types=1);

use Phil\PagedMedia\Gotenberg\Exception\GotenbergFailure;
use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\PropertyFetch\RenamePropertyRector;
use Rector\Renaming\ValueObject\RenameProperty;

return static function (RectorConfig $rectorConfig): void {
    // 0.1.2: the name of the constructor's parameter, apart from the trace of an exception.
    $rectorConfig->ruleWithConfigurationComposerVersionBound(RenamePropertyRector::class, [
        new RenameProperty(GotenbergFailure::class, 'trace', 'traceId'),
    ], 'phil/paged-media', '>=0.1.2');
};
