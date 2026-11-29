<?php

declare(strict_types=1);

/*
 * The codec on stored definitions nobody wrote. Read as a field set and as a kit list, the input gives a definition or
 * is refused with InvalidEncoding; a definition it gives encodes to the same JSON twice, and a field set validates an
 * empty input without throwing.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\CustomFields\Exception\InvalidEncoding;
use Phil\CustomFields\JsonCodec;
use Phil\CustomFields\Validator;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$codec = new JsonCodec();
$validator = new Validator();

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($codec, $validator): void {
    try {
        $set = $codec->decodeFieldSet($input);
        $json = $codec->encodeFieldSet($set);

        if ($codec->encodeFieldSet($codec->decodeFieldSet($json)) !== $json) {
            throw new LogicException('A decoded field set does not encode to the same JSON twice.');
        }

        $validator->validate($set, []);
    } catch (InvalidEncoding) {
    }

    try {
        $kits = $codec->decodeKits($input);
        $json = $codec->encodeKits($kits);

        if ($codec->encodeKits($codec->decodeKits($json)) !== $json) {
            throw new LogicException('A decoded kit list does not encode to the same JSON twice.');
        }
    } catch (InvalidEncoding) {
    }
});
$config->setMaxLen(8192);
