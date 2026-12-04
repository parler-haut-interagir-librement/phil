<?php

declare(strict_types=1);

/*
 * The address a message shows: on any text, ShownAddress::of() gives at most 100 characters on one line, never a
 * query nor a fragment, and an absolute address by its origin alone, `/` or `/…` after it; ShownAddress::in() puts any
 * text on one line, each address in it shown so. Never an exception.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\Url\ShownAddress;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $shown = ShownAddress::of($input);

    if (mb_strlen($shown) > ShownAddress::MAX_LENGTH || 1 === preg_match('/[\x00-\x1F\x7F?#]/', $shown)) {
        throw new LogicException(sprintf('"%s" is shown as "%s".', $input, $shown));
    }

    if (1 === preg_match('~^[a-z][a-z0-9+.\-]*+://~i', $shown) && 1 !== preg_match('~^[a-z][a-z0-9+.\-]*+://[^/\\\\@]*+(?:/…?)?$~i', mb_substr($shown, 0, ShownAddress::MAX_LENGTH - 2))) {
        throw new LogicException(sprintf('"%s" is shown as "%s", more than its origin.', $input, $shown));
    }

    $text = ShownAddress::in($input);

    if (1 === preg_match('/[\x00-\x1F\x7F]/', $text)) {
        throw new LogicException(sprintf('"%s" is not on one line: "%s".', $input, $text));
    }
});
$config->setMaxLen(4096);
