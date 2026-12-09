<?php

declare(strict_types=1);

/*
 * What a person without an account asks to correct, on words nobody wrote: kept trimmed, valid UTF-8 and within
 * 2,000 characters, or refused with the bundle's own exception; never another error nor a warning.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\PrivacyBundle\Domain\Exception\InvalidPrivacyValue;
use Phil\PrivacyBundle\Domain\GuestRequest\GuestRectification;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$at = new DateTimeImmutable('2026-12-09 12:00:00 UTC');

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($at): void {
    try {
        $correction = new GuestRectification('r1', 'person@example.org', $input, $at, $at)->correction;
    } catch (InvalidPrivacyValue) {
        return;
    }

    if ('' === $correction || $correction !== trim($correction) || !mb_check_encoding($correction, 'UTF-8')
        || mb_strlen($correction, 'UTF-8') > GuestRectification::MAX_CORRECTION_CHARACTERS) {
        throw new LogicException('A rectification was kept that the person who answers could not read.');
    }
});
$config->setMaxLen(2100);
