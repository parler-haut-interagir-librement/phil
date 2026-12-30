<?php

declare(strict_types=1);

use Phil\Ddd\Exception\InvalidValue;
use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\Name\RenameClassRector;

return static function (RectorConfig $rectorConfig): void {
    // 0.3: a refused value throws the exception of phil/ddd.
    $rectorConfig->ruleWithConfigurationComposerVersionBound(RenameClassRector::class, [
        'Phil\CommerceConsignmentBundle\Domain\Exception\InvalidValue' => InvalidValue::class,
    ], 'phil/commerce-consignment-bundle', '>=0.3');
};
