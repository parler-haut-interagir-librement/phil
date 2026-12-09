<?php

declare(strict_types=1);

/*
 * The reader of a Link header, on headers nobody wrote: it never fails, and every target it gives is written between
 * angle brackets in the header, without one inside.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\WebmentionBundle\Application\Sending\LinkHeader;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    foreach (LinkHeader::webmentionTargets($input) as $target) {
        if (!str_contains($input, '<'.$target.'>') || str_contains($target, '<') || str_contains($target, '>')) {
            throw new LogicException(sprintf('The target "%s" is not written between angle brackets.', $target));
        }
    }
});
