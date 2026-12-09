<?php

declare(strict_types=1);

/*
 * The comments of security.txt on text nobody wrote, one comment between each NUL: they are refused with
 * `InvalidValue`, and nothing else, or each written on a line of its own after a "#", and no comment adds a line, a
 * field, or a character a reader might take for the end of a line.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\WellKnownBundle\Domain\Exception\InvalidValue;
use Phil\WellKnownBundle\Domain\ValueObject\SecurityTxt;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $comments = explode("\0", $input);

    try {
        $file = new SecurityTxt(['mailto:security@example.com'], new DateTimeImmutable('2027-06-30T00:00:00Z'), comments: $comments)->toString();
    } catch (InvalidValue) {
        return;
    }

    if (1 !== preg_match('//u', $file) || 1 === preg_match('/[^\P{Cc}\n]|[\x{2028}\x{2029}]/u', $file)) {
        throw new LogicException('A security.txt file is not UTF-8, or holds a character that may end a line.');
    }

    $lines = explode("\n", $file);

    if (count($lines) !== count($comments) + 3 || '' !== array_pop($lines)) {
        throw new LogicException('A comment added a line, or took one away.');
    }

    foreach ($comments as $index => $comment) {
        if (rtrim('# '.$comment) !== $lines[$index]) {
            throw new LogicException('A comment is not written on its line after a "#".');
        }
    }

    if (['Contact: mailto:security@example.com', 'Expires: 2027-06-30T00:00:00Z'] !== array_slice($lines, count($comments))) {
        throw new LogicException('A comment changed the fields after it.');
    }
});
$config->setMaxLen(4096);
