<?php

declare(strict_types=1);

/*
 * The identifier of an email on any bytes a header could carry: an identifier kept is 1 to 250 printable ASCII
 * characters in lowercase, without space or angle bracket, and read again it stays the same.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\HelpdeskBundle\Domain\ValueObject\MessageId;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $mail = MessageId::fromHeader($input);

    if (!$mail instanceof MessageId) {
        return;
    }

    if (1 !== preg_match('/^[\x21-\x3B\x3D\x3F-\x7E]{1,250}$/D', $mail->value) || strtolower($mail->value) !== $mail->value) {
        throw new LogicException('An identifier kept holds a character it should not, or is out of its bounds.');
    }

    if (MessageId::fromHeader($mail->value)?->value !== $mail->value) {
        throw new LogicException('An identifier read twice changes.');
    }
});
