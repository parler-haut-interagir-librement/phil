<?php

declare(strict_types=1);

/*
 * Any bytes read as the code of a member card, as a scanned address gives it: refused, or read back as given, 32
 * lowercase hexadecimal digits.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\MembershipBundle\Domain\Membership\CardCode;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $code = CardCode::read($input);

    if ($code instanceof CardCode && ($code->value !== $input || 1 !== preg_match('/\A[0-9a-f]{32}\z/', $input))) {
        throw new LogicException('A card code does not read back as 32 lowercase hexadecimal digits.');
    }
});
