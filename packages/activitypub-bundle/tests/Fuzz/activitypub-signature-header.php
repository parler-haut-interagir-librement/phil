<?php

declare(strict_types=1);

/*
 * The reader of a Signature header, on headers nobody wrote: it refuses with SignatureRefused or gives a keyId and a
 * signature that are never empty, and signed headers in lowercase without an empty name.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\ActivitypubBundle\Application\Signature\SignatureHeader;
use Phil\ActivitypubBundle\Domain\Exception\SignatureRefused;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $header = SignatureHeader::parse($input);
    } catch (SignatureRefused) {
        return;
    }

    if ('' === $header->keyId || '' === $header->signature || in_array('', $header->headers, true)) {
        throw new LogicException('An empty keyId, signature or header name was accepted.');
    }

    foreach ($header->headers as $name) {
        if (strtolower($name) !== $name) {
            throw new LogicException(sprintf('The header name "%s" is not in lowercase.', $name));
        }
    }
});
