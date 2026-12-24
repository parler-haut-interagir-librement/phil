<?php

declare(strict_types=1);

/*
 * Any bytes typed as a word: checked without an error, kept as typed, and given only corrections that are other listed
 * words within reach.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\Dictionary\EditDistance;
use Phil\Dictionary\ProjectLexicon;
use Phil\Dictionary\SpellCheck;
use Phil\Dictionary\WordForm;
use Phil\Dictionary\WordListSpeller;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$words = ['dragon' => 30, 'dragons' => 8, 'Élodie' => 5, 'mélodie' => 40, 'straße' => 2, 'éè' => 1];
$check = new SpellCheck(new WordListSpeller(['fr' => $words]), new ProjectLexicon('Valombre'), 10);

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($check, $words): void {
    $suggestions = $check->check($input, 'fr-CA');

    if ($suggestions->typed !== $input || $suggestions->choose() !== $input) {
        throw new LogicException('The typed word was not kept as typed.');
    }
    if ($suggestions->isKnown && [] !== $suggestions->candidates) {
        throw new LogicException('A known word was given corrections.');
    }
    $key = WordForm::key($input);
    foreach ($suggestions->candidates as $candidate) {
        $distance = null === $key ? -1 : EditDistance::between($key, (string) WordForm::key($candidate));
        if (!isset($words[$candidate]) || $distance < 1 || $distance > WordListSpeller::MAX_DISTANCE) {
            throw new LogicException('A correction is not a listed word within reach of the typed one.');
        }
    }
    if (0 !== EditDistance::between($input, $input)) {
        throw new LogicException('A word is at a distance from itself.');
    }
});
