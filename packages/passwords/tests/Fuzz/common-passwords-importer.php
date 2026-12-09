<?php

declare(strict_types=1);

/*
 * The importer of common passwords on lists nobody wrote, valid UTF-8 or not: it keeps entries the estimator accepts or
 * refuses the list, and the file it writes gives back exactly the entries kept, as PHP reads its string literals.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\Passwords\Data\CommonPasswordsImporter;
use Phil\Passwords\Exception\InvalidDictionary;
use Phil\Passwords\Strength\Dictionary;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$importer = new CommonPasswordsImporter();

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($importer): void {
    try {
        $entries = $importer->select(explode("\n", $input), 3);
    } catch (InvalidDictionary) {
        return;
    }

    Dictionary::of('fuzz', $entries);

    $literals = [];

    foreach (token_get_all($importer->render($entries, 'Notice')) as $token) {
        if (is_array($token) && \T_CLOSE_TAG === $token[0]) {
            throw new LogicException('The file closes PHP.');
        }

        if (is_array($token) && \T_CONSTANT_ENCAPSED_STRING === $token[0]) {
            $literals[] = strtr(substr($token[1], 1, -1), ['\\\\' => '\\', "\\'" => "'"]);
        }
    }

    if ($literals !== $entries) {
        throw new LogicException('The file does not give the entries back.');
    }
});
$config->setMaxLen(512);
