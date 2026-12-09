<?php

declare(strict_types=1);

/*
 * The domain reader and the proof on any input: the first line is read as a domain, the rest as TXT records and as a
 * file. A domain is read or refused with InvalidMark, nothing else; a domain read is lowercase ASCII, of 253 characters
 * at most, reads back the same, and makes a valid proof; a proof is found only where its value stands alone on a line.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\VerificationMarks\DomainName;
use Phil\VerificationMarks\DomainProof;
use Phil\VerificationMarks\Exception\InvalidMark;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    [$domain, $rest] = explode("\n", $input, 2) + [1 => ''];

    try {
        $domain = DomainName::of($domain);
    } catch (InvalidMark) {
        return;
    }

    if (strlen($domain) > DomainName::MAX_LENGTH || 1 !== preg_match('/^[a-z0-9.-]+$/D', $domain) || DomainName::of($domain) !== $domain) {
        throw new LogicException('A domain read is out of its bounds or does not read back the same.');
    }

    $proof = new DomainProof(DomainProof::DEFAULT_NAME, $domain, '0123456789abcdef0123456789abcdef');
    // Within the bounds of a proof: the file is read whole, the records only as far as the hundredth.
    $rest = substr($rest, 0, 4096);
    $lines = explode("\n", $rest);

    if ($proof->isFoundIn(array_slice($lines, 0, DomainProof::MAX_RECORDS), $rest) !== in_array($proof->value(), array_map(trim(...), $lines), true)) {
        throw new LogicException('A proof is found where its value does not stand alone on a line, or missed where it does.');
    }
});
