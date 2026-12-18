<?php

declare(strict_types=1);

/*
 * Any bytes typed as a guardian's address: named, whatever they are, by `guardian-` and 64 hexadecimal digits, the
 * same for the address in lowercase, never by a value the library refuses as an identifier.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\GuardianConsentBundle\Application\KeyedGuardianIdentifiers;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$guardians = new KeyedGuardianIdentifiers('a key of the guardians, long enough to fuzz');

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($guardians): void {
    $identifier = $guardians->of($input)->value;

    if (1 !== preg_match('/^guardian-[0-9a-f]{64}$/D', $identifier) || $identifier !== $guardians->of(mb_strtolower($input, 'UTF-8'))->value) {
        throw new LogicException('An address is named otherwise: '.bin2hex($input));
    }
});
