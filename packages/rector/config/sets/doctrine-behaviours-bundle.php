<?php

declare(strict_types=1);

use Phil\DoctrineBehaviours\BinaryKeysListener;
use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\Name\RenameClassRector;

return static function (RectorConfig $rectorConfig): void {
    // 0.3: the listener moved to phil/doctrine-behaviours.
    $rectorConfig->ruleWithConfigurationComposerVersionBound(RenameClassRector::class, [
        'Phil\DoctrineBehavioursBundle\Infrastructure\Doctrine\BinaryKeysListener' => BinaryKeysListener::class,
    ], 'phil/doctrine-behaviours-bundle', '>=0.3');
};
