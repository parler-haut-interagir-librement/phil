<?php

declare(strict_types=1);

/*
 * The reading of stored dismissals nobody wrote, from a cookie or the browser's storage. Any input gives dismissals
 * without throwing, within the limit of keys; what they store reads back to the same dismissals, and their keys check
 * against announcements built from them.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\AnnouncementBar\Announcement;
use Phil\AnnouncementBar\Dismissals;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $dismissals = Dismissals::fromString($input);

    if (count($dismissals) > Dismissals::MAX_KEYS) {
        throw new LogicException('Stored dismissals hold at most the limit of keys.');
    }

    $stored = $dismissals->toString();

    if (Dismissals::fromString($stored)->keys() !== $dismissals->keys()) {
        throw new LogicException('Stored dismissals do not read back to the same keys.');
    }

    $announcements = [];

    foreach ($dismissals->keys() as $key) {
        $announcements[] = new Announcement(substr($key, 0, (int) strrpos($key, '.')), 'Fuzzed');
    }

    $dismissals->prunedTo($announcements);
});
$config->setMaxLen(Dismissals::MAX_STORED_LENGTH + 16);
