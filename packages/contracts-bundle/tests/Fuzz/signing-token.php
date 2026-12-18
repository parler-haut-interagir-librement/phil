<?php

declare(strict_types=1);

/*
 * Any bytes read as the token of a signing link: refused, or read back as given, 43 base64url characters.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\ContractsBundle\Domain\Signing\SigningToken;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $token = SigningToken::read($input);

    if ($token instanceof SigningToken && ($token->value !== $input || 1 !== preg_match('/\A[A-Za-z0-9_-]{43}\z/', $input))) {
        throw new LogicException('A signing token does not read back as 43 base64url characters.');
    }
});
