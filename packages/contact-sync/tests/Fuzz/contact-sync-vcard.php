<?php

declare(strict_types=1);

/*
 * The reading of vCards nobody wrote: each input gives a reading or UnreadableVCard, never another exception nor a
 * warning. A reading written back and read again keeps the same lines and the same groups, so that sending a card to the server loses
 * nothing the card does not map.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\ContactSync\Exception\UnreadableVCard;
use Phil\ContactSync\VCardReader;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $reading = VCardReader::read($input);
    } catch (UnreadableVCard) {
        return;
    }

    $again = VCardReader::read($reading->toVCard());

    if ($again->kept !== $reading->kept) {
        throw new LogicException('A card written back lost or changed a line it kept.');
    }

    // Not in the same order: the card writes its lines in its own.
    if ($again->groups !== $reading->groups) {
        throw new LogicException('A card written back lost or changed the group of a line.');
    }
});
$config->setMaxLen(4096);
