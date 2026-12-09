<?php

declare(strict_types=1);

/*
 * The reading of public keys nobody wrote, as COSE and as SPKI: each input gives a key of one of the three algorithms,
 * or MalformedInput, never another exception nor a warning.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\WebauthnStepUp\Exception\MalformedInput;
use Phil\WebauthnStepUp\PublicKey;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    foreach ([PublicKey::fromCose(...), PublicKey::fromSpki(...)] as $read) {
        try {
            $key = $read($input);
        } catch (MalformedInput) {
            continue;
        }

        if ($key->verify('input', '')) {
            throw new LogicException('A key verified an empty signature.');
        }
    }
});
$config->setMaxLen(2048);
