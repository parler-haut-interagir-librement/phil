<?php

declare(strict_types=1);

/*
 * Any bytes given as a pronunciation: refused only when not UTF-8, and every unexpected sign named within the very
 * cluster of the transcription it sits in.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\Dictionary\Exception\InvalidLexicalData;
use Phil\Dictionary\IpaValidator;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $signs = IpaValidator::unexpectedSigns($input);
    } catch (InvalidLexicalData) {
        if (mb_check_encoding($input, 'UTF-8')) {
            throw new LogicException('A transcription in UTF-8 was refused.');
        }

        return;
    }
    $clusters = grapheme_str_split($input);
    foreach ($signs as $sign) {
        if (!is_array($clusters) || ($clusters[$sign->offset] ?? null) !== $sign->cluster) {
            throw new LogicException('An unexpected sign was not named within its own cluster.');
        }
        if (!str_contains((string) Normalizer::normalize($sign->cluster, Normalizer::NFD), $sign->sign)) {
            throw new LogicException('An unexpected sign is not in the cluster shown.');
        }
    }
    if (IpaValidator::isValid($input) !== ('' !== trim($input) && [] === $signs)) {
        throw new LogicException('A transcription was valid with unexpected signs, or blank.');
    }
});
