<?php

declare(strict_types=1);

/*
 * Any bytes read as an HLS media playlist: refused with InvalidPlaylist, or read into a timeline whose segments follow
 * one another, whose gaps lie inside it, and from which every place resumes inside it or nowhere.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\LiveStreamBundle\Domain\Exception\InvalidPlaylist;
use Phil\LiveStreamBundle\Domain\Service\MediaPlaylistReader;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $recording = new MediaPlaylistReader()->read($input);
    } catch (InvalidPlaylist) {
        return;
    }

    $end = 0;

    foreach ($recording->segments as $segment) {
        if ($segment->start !== $end || $segment->duration < 0) {
            throw new LogicException('The segments do not follow one another.');
        }

        $end = $segment->end();
    }

    foreach ($recording->gaps() as $gap) {
        if ($gap->from < 0 || $gap->to > $end || $gap->duration() <= 0) {
            throw new LogicException('A gap lies outside the recording.');
        }
    }

    foreach ([0, intdiv($end, 2), $end] as $place) {
        $resumed = $recording->resumeFrom($place);

        if (null !== $resumed && ($resumed < $place || $resumed >= $end)) {
            throw new LogicException('A place resumes outside the recording.');
        }
    }
});
