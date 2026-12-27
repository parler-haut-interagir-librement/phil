<?php

declare(strict_types=1);

/*
 * One racer of ServerTestCase: connects to the server, waits until the starting file exists, does its part, and prints
 * "done", or the reason of the refusal.
 */

use Phil\SpeakersBundle\Application\Attendee;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Exception\NotFound;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;
use Phil\SpeakersBundle\Tests\Integration\ServerTestCase;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;

// The monorepo's, or that of the package installed alone.
foreach ([dirname(__DIR__, 4).'/vendor/autoload.php', dirname(__DIR__, 2).'/vendor/autoload.php'] as $autoload) {
    if (is_file($autoload)) {
        require $autoload;

        break;
    }
}

$arguments = is_array($_SERVER['argv'] ?? null) ? array_map(static fn (mixed $argument): string => is_string($argument) ? $argument : '', array_values($_SERVER['argv'])) : [];
[, $url, $directory, $barrier, $racer, $what, $first, $second] = [...$arguments, '', '', '', '', '', '', '', ''];
$world = new World(ServerTestCase::connect($url), files: $directory);
$world->registrations->people = [new Attendee('zoe', 'Zoé', 'zoe@example.org')];
$world->eventRows->get('spring');
$file = in_array($what, ['slides', 'slides_or_remove'], true) ? $world->file() : '';
$deadline = microtime(true) + 10.0;

while (!file_exists($barrier) && microtime(true) < $deadline) {
    usleep(500);
}

try {
    $done = match ($what) {
        'create' => $world->speakers->create(new SpeakerProfile('Ana'), 'ana@example.org'),
        'event' => $world->events->save('summer', 'Summer by '.$racer, 'America/Toronto', World::moment('2027-07-10 09:00'), World::moment('2027-07-11 18:00')),
        'invite' => $world->events->invite('spring', $first),
        'link' => $world->links->issue('spring', $first),
        'rewrite' => $world->space->rewriteTalk($first, $second, 'Written by '.$racer, null, 1),
        'slides' => $world->slides->addFile($first, 'Slides '.$racer, $file),
        'message' => $world->messages->send($second, $first, 'From '.$racer, 'Text'),
        'feedback' => (static function () use ($world, $first, $racer): void {
            $world->clock->modify('2027-04-10 15:00');
            $world->feedback->give($first, 'zoe', (int) $racer);
        })(),
        'claim' => $world->messageRows->claim($first, 'zoe', $world->clock->now()),
        'slides_or_remove' => '1' === $racer ? $world->talks->remove($first) : $world->slides->addFile($first, 'Slides '.$racer, $file),
        'talk_or_remove' => '1' === $racer ? $world->events->remove('spring') : $world->talks->create('spring', 'Talk '.$racer),
        default => throw new InvalidArgumentException($what),
    };
    echo false === $done ? 'taken' : 'done', "\n";
} catch (InputRefused $refused) {
    echo $refused->refusal->value, "\n";
} catch (NotFound) {
    echo "not found\n";
} finally {
    if (is_file($file)) {
        unlink($file);
    }
}
