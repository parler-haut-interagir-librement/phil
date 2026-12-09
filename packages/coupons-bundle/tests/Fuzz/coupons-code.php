<?php

declare(strict_types=1);

/*
 * The reading of a code as a person typed it, on texts nobody wrote: it never fails, and a code it reads is 4 to 32
 * uppercase letters and digits, the text typed without its spaces, tabs and hyphens, in uppercase.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\CouponsBundle\Domain\Code;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $code = Code::tryFrom($input);

    if (!$code instanceof Code) {
        return;
    }

    if (1 !== preg_match('/^[A-Z0-9]{4,32}$/D', $code->value) || $code->value !== strtoupper(str_replace([' ', '-', "\t"], '', $input))) {
        throw new LogicException(sprintf('"%s" was read as "%s".', $input, $code->value));
    }

    if (!Code::of($code->grouped())->equals($code)) {
        throw new LogicException(sprintf('"%s" is not read back from its groups.', $code->value));
    }
});
