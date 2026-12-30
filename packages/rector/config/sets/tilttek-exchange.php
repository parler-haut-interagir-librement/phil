<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\MethodCall\RenameMethodRector;
use Rector\Renaming\ValueObject\MethodCallRename;

return static function (RectorConfig $rectorConfig): void {
    // 0.3: the key names the hold, a spending or not.
    $rectorConfig->ruleWithConfigurationComposerVersionBound(RenameMethodRector::class, [
        new MethodCallRename('Tilttek\Exchange\Reservation\Reservation', 'spendingKey', 'holdKey'),
    ], 'tilttek/exchange', '>=0.3');
};
