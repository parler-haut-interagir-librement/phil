<?php

declare(strict_types=1);

/*
 * The reader of the Signature-Input and Signature headers (RFC 9421), written on two lines, on headers nobody wrote: it
 * refuses with SignatureRefused, or gives a signature that writes and reads back the same.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\ActivitypubBundle\Application\Signature\MessageSignature;
use Phil\ActivitypubBundle\Domain\Exception\SignatureRefused;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    [$description, $signature] = explode("\n", $input, 2) + [1 => ''];

    try {
        $read = MessageSignature::parse($description, $signature);
    } catch (SignatureRefused) {
        return;
    }

    $headers = $read->toHeaders();

    if (MessageSignature::parse($headers['Signature-Input'], $headers['Signature']) !== $read) {
        throw new LogicException('A signature does not read back as it was written.');
    }
});
