<?php

declare(strict_types=1);

/*
 * The visitor name on any bytes a form could send: a name is cleaned or refused with InvalidVisitor, nothing else; a
 * name kept is valid UTF-8, on one line, without control or formatting characters, without white space around it nor
 * two spaces in a row, of 1 to 80 characters, and cleaned again it stays the same.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\LiveChat\Exception\InvalidVisitor;
use Phil\LiveChat\VisitorName;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $name = VisitorName::normalize($input);
    } catch (InvalidVisitor) {
        return;
    }

    if (null === $name) {
        return;
    }

    if (!mb_check_encoding($name, 'UTF-8') || 1 === preg_match('/[\p{C}\x{2028}\x{2029}]|\s\s|^\s|\s$/u', $name)) {
        throw new LogicException('A visitor name kept holds a character it should not.');
    }

    $length = mb_strlen($name, 'UTF-8');

    if ($length < 1 || $length > VisitorName::MAX_LENGTH) {
        throw new LogicException('A visitor name kept is out of its bounds.');
    }

    if (VisitorName::normalize($name) !== $name) {
        throw new LogicException('A visitor name cleaned twice changes.');
    }
});
