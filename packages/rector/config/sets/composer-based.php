<?php

declare(strict_types=1);

use Phil\Rector\PhilSetList;
use Rector\Config\RectorConfig;

return static function (RectorConfig $rectorConfig): void {
    $rectorConfig->sets([
        PhilSetList::COMMERCE_CONSIGNMENT_BUNDLE,
        PhilSetList::DATA_TABLE_BUNDLE,
        PhilSetList::DDD_BUNDLE,
        PhilSetList::DOCTRINE_BEHAVIOURS_BUNDLE,
        PhilSetList::ENUMS,
        PhilSetList::IDENTITY_PROVIDER_BUNDLE,
        PhilSetList::PAGED_MEDIA,
        PhilSetList::TILTTEK_EXCHANGE,
    ]);
};
