<?php

declare(strict_types=1);

/*
 * The segment counter and the keyword reader on any bytes: a text is counted or refused with InvalidSms, nothing else;
 * a text counted is GSM-7 exactly when no character moved it to UCS-2, takes no fewer segments than its units ask for
 * and no segment for nothing; a keyword is read from any bytes without an error, and only from a short message.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\SmsBundle\Domain\Encoding;
use Phil\SmsBundle\Domain\Exception\InvalidSms;
use Phil\SmsBundle\Domain\Keyword;
use Phil\SmsBundle\Domain\Segments;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $keyword = Keyword::fromMessage($input);

    if ($keyword instanceof Keyword && strlen($input) > 40) {
        throw new LogicException('A keyword was read from a long message.');
    }

    try {
        $count = Segments::count($input);
    } catch (InvalidSms) {
        return;
    }

    if ((Encoding::Gsm7 === $count->encoding) !== ([] === $count->ucs2Triggers)) {
        throw new LogicException('The alphabet does not match the characters that moved the text to UCS-2.');
    }

    if (count(array_unique($count->ucs2Triggers)) !== count($count->ucs2Triggers)) {
        throw new LogicException('A character that moved the text to UCS-2 is named twice.');
    }

    $least = $count->units <= $count->encoding->singleSegment()
        ? ('' === $input ? 0 : 1)
        : (int) ceil($count->units / $count->encoding->concatenatedSegment());

    if ($count->segments < $least || $count->segments > max(1, 2 * $least)) {
        throw new LogicException('The segments do not match the units.');
    }
});
