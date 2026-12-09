<?php

declare(strict_types=1);

/*
 * The link-back reader on any page: it answers true or false and throws nothing, whatever the bytes; and a page that
 * holds no "me" anywhere never links back.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\VerificationMarks\RelMeReader;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$reader = new RelMeReader();

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($reader): void {
    $found = $reader->linksBack($input, 'https://ana.example/', 'https://social.example/@ana');

    if ($found && false === stripos($input, 'me')) {
        throw new LogicException('A page without "me" was read as linking back.');
    }

    if ($found && false === stripos($input, '@ana') && false === stripos($input, '%40ana')) {
        throw new LogicException('A page that names no profile was read as linking back.');
    }
});
