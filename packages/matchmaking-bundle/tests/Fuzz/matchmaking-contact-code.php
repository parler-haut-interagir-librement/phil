<?php

declare(strict_types=1);

/*
 * What a scanner hands the bundle from a QR code, as any string. A code is read or refused with InvalidContactCode,
 * nothing else; one read is exactly the address its offer signs, so that no other spelling of a code passes.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\MatchmakingBundle\Application\ContactCodeSigner;
use Phil\MatchmakingBundle\Domain\Exception\InvalidContactCode;
use Symfony\Component\Clock\MockClock;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$signer = new ContactCodeSigner('the secret of the fuzzed site', 'https://example.com/contact', new MockClock('@0'));

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($signer): void {
    try {
        $code = $signer->verify($input);
    } catch (InvalidContactCode) {
        return;
    }

    if ($signer->sign($code) !== $input) {
        throw new LogicException('A code was read that its offer does not sign.');
    }
});
