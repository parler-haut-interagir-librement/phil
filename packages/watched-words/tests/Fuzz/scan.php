<?php

declare(strict_types=1);

/*
 * The scanner and the codec on values nobody wrote. Read as a text, the input is scanned against a fixed list: the
 * scan gives a result whose rewritten form and segments come out without throwing, or refuses a text that is not
 * UTF-8 with InvalidInput. Read as a stored list, the codec gives a list or refuses with InvalidEncoding; a list it
 * gives encodes to the same JSON again, compiles, and scans a sample text.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\WatchedWords\Action;
use Phil\WatchedWords\Evasion;
use Phil\WatchedWords\Exception\InvalidEncoding;
use Phil\WatchedWords\Exception\InvalidInput;
use Phil\WatchedWords\JsonCodec;
use Phil\WatchedWords\PatternKind;
use Phil\WatchedWords\Scanner;
use Phil\WatchedWords\WatchedWord;
use Phil\WatchedWords\WatchList;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$codec = new JsonCodec();
$scanner = new Scanner(new WatchList([
    new WatchedWord('block', 'fuck', Action::Block),
    new WatchedWord('censor', '*cunt*', Action::Censor),
    new WatchedWord('replace', 'darn it', Action::Replace, 'oh well'),
    new WatchedWord('link', 'faq', Action::Link, 'https://example.com/faq'),
    new WatchedWord('tag', 'spoil*', Action::Tag, 'spoilers'),
    new WatchedWord('hold', '\d{3}-\d{4}', Action::Hold, null, PatternKind::Regex),
    new WatchedWord('flag', 'NASA', Action::Flag, null, PatternKind::Words, true),
    new WatchedWord('phrase', 'kill * now', Action::Hold),
], ['scunthorpe'], new Evasion(spacedLetters: true)));

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($codec, $scanner): void {
    try {
        $result = $scanner->scan($input);
        $result->segments();
        $result->rewritten('*');
        $result->outcome();
        $result->tags();

        foreach ($result->hits as $hit) {
            if (substr($input, $hit->offset, $hit->length) !== $hit->text) {
                throw new LogicException('A hit does not cover its own text.');
            }
        }
    } catch (InvalidInput) {
        if (mb_check_encoding($input, 'UTF-8')) {
            throw new LogicException('A UTF-8 text was refused.');
        }
    }

    try {
        $list = $codec->decode($input);
    } catch (InvalidEncoding) {
        return;
    }

    $json = $codec->encode($list);

    if ($codec->encode($codec->decode($json)) !== $json) {
        throw new LogicException('A decoded list does not encode to the same JSON twice.');
    }

    new Scanner($list)->scan('Fuuuck this $h!7, darn it: see the FAQ at 555-1234 in Scunthorpe.')->rewritten();
});
$config->setMaxLen(4096);
