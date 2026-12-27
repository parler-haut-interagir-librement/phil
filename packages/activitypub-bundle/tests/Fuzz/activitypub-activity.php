<?php

declare(strict_types=1);

/*
 * The reading of an activity posted to an inbox, on bodies nobody wrote: it refuses with InvalidDocument or gives an
 * activity whose id and actor are https addresses.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\ActivitypubBundle\Domain\Exception\InvalidDocument;
use Phil\ActivitypubBundle\Domain\ValueObject\Activity;
use Phil\ActivitypubBundle\Domain\ValueObject\Document;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $activity = Activity::fromArray(Document::decode($input));
    } catch (InvalidDocument) {
        return;
    }

    foreach ([$activity->id->value, $activity->actor->value] as $address) {
        if (!str_starts_with($address, 'https://')) {
            throw new LogicException(sprintf('The address "%s" is not https.', $address));
        }
    }
});
