<?php

declare(strict_types=1);

/*
 * Any bytes read as stored information: refused with InvalidAccessibilityInfo, or read into information whose writing
 * reads back to the same writing, with the same gaps, and whose amenity features are each offer once.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\AccessibilityInfo\Exception\InvalidAccessibilityInfo;
use Phil\AccessibilityInfo\Format\AccessibilityInfoJson;
use Phil\AccessibilityInfo\View\SchemaOrg;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $info = AccessibilityInfoJson::decode($input);
    } catch (InvalidAccessibilityInfo) {
        return;
    }

    $written = AccessibilityInfoJson::encode($info);
    $read = AccessibilityInfoJson::decode($written);

    if (AccessibilityInfoJson::encode($read) !== $written) {
        throw new LogicException('Information does not read back as it was written.');
    }

    if ($read->gaps() !== $info->gaps()) {
        throw new LogicException('Information read back has other gaps.');
    }

    $names = array_column(SchemaOrg::amenityFeatures($info), 'name');

    if (count(array_unique($names)) !== count($names) || count($names) < count($info->offers)) {
        throw new LogicException('An amenity feature is missing or written twice.');
    }
});
