<?php

declare(strict_types=1);

/*
 * The JSON readers on values nobody wrote: whatever they read, they give a story or a reading, or refuse with an
 * exception of the library, never throw anything else nor warn. A story they give writes back to the same text, is
 * checked, started and offered; a reading encodes back to what it decodes to.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\Rules\Type\ConditionTypes;
use Phil\StoryGraph\Check\GraphChecker;
use Phil\StoryGraph\Exception\StoryGraphException;
use Phil\StoryGraph\Json\ReadingCodec;
use Phil\StoryGraph\Json\StoryReader;
use Phil\StoryGraph\Json\StoryWriter;
use Phil\StoryGraph\Navigator;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$reader = new StoryReader(ConditionTypes::builtIn());
$writer = new StoryWriter();
$codec = new ReadingCodec();
$checker = new GraphChecker();
$navigator = new Navigator();

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($reader, $writer, $codec, $checker, $navigator): void {
    try {
        $story = $reader->fromJson($input);
    } catch (StoryGraphException) {
        try {
            $reading = $codec->decode($input);
        } catch (StoryGraphException) {
            return;
        }

        if ($codec->encode($codec->decode($codec->encode($reading))) !== $codec->encode($reading)) {
            throw new LogicException('A decoded reading does not encode back to itself.');
        }

        return;
    }

    $json = $writer->toJson($story);

    if ($writer->toJson($reader->fromJson($json)) !== $json) {
        throw new LogicException('A story read does not write back to itself.');
    }

    $checker->check($story);
    $reading = $navigator->start($story);

    foreach ($navigator->choices($story, $reading) as $option) {
        if ($option->open) {
            $navigator->choose($story, $reading, $option->choice->id);
        }
    }
});
$config->setMaxLen(8192);
