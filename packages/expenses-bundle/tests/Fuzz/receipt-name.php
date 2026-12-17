<?php

declare(strict_types=1);

/*
 * Any bytes given as a receipt's name: refused, or valid UTF-8 of 1 to 255 characters, trimmed, without a slash, a
 * backslash, a control or an invisible character.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\ExpensesBundle\Domain\Claim\ReceiptFile;
use Phil\ExpensesBundle\Domain\Exception\ExpenseRefused;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $file = new ReceiptFile('files/receipt', $input, 'application/pdf');
    } catch (ExpenseRefused) {
        return;
    }

    $name = $file->name;

    if (!mb_check_encoding($name, 'UTF-8') || '' === $name || $name !== trim($name) || mb_strlen($name) > 255 || false !== strpbrk($name, "/\\\x00\x0A\x0D\x7F") || 1 === preg_match('/[\p{Cc}\p{Cf}]/u', $name)) {
        throw new LogicException('A receipt name holds what it may not: '.bin2hex($name));
    }
});
