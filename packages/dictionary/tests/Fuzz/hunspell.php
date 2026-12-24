<?php

declare(strict_types=1);

/*
 * Any bytes given as a Hunspell affix file: read or refused with InvalidLexicalData, never another error; the words
 * it then knows are checked and corrected without an error.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\Dictionary\Exception\InvalidLexicalData;
use Phil\Dictionary\Hunspell\HunspellDictionary;
use Phil\Dictionary\Hunspell\HunspellSpeller;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $dictionary = HunspellDictionary::fromStrings($input, "4\ndragon/S\nplay/RSD\ncity/SAa\nnon/123\n");
    } catch (InvalidLexicalData) {
        return;
    }
    $speller = new HunspellSpeller(['en' => $dictionary]);
    foreach (['dragons', 'replay', 'cities', 'dargon', 'PLAYED'] as $word) {
        $candidates = $speller->candidates($word, 'en', 3);
        if (count($candidates) > 3 || in_array($word, $candidates, true)) {
            throw new LogicException('A correction was the typed word, or past the limit.');
        }
        $speller->isKnown($word, 'en');
    }
});
