<?php

declare(strict_types=1);

/*
 * The Twee reader on sources nobody wrote: whatever it reads, it gives a story or refuses with an exception of the
 * library, never throws anything else nor warns. A story it gives is checked and, when the writer accepts it, written
 * as Twee that reads back to the same Twee.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\StoryGraph\Check\GraphChecker;
use Phil\StoryGraph\Exception\InvalidTwee;
use Phil\StoryGraph\Exception\StoryGraphException;
use Phil\StoryGraph\Twee\TweeReader;
use Phil\StoryGraph\Twee\TweeWriter;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$reader = new TweeReader();
$writer = new TweeWriter();
$checker = new GraphChecker();

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($reader, $writer, $checker): void {
    try {
        $story = $reader->read($input, 'fuzz')->story;
    } catch (StoryGraphException) {
        return;
    }

    $checker->check($story);

    try {
        $twee = $writer->write($story);
    } catch (InvalidTwee) {
        return;
    }

    if ($writer->write($reader->read($twee)->story) !== $twee) {
        throw new LogicException('Written Twee does not read back to itself.');
    }
});
$config->setMaxLen(8192);
