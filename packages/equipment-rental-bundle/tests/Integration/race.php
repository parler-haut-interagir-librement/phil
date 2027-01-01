<?php

declare(strict_types=1);

/*
 * One request of the races of the integration tests, in its own process and on its own connection: it prints `ready`,
 * waits for its input to close, makes its gesture, and prints `done`, `refused` or `retry`, then the events it sent.
 *
 *     php race.php <url> <gesture> <rental, or ->
 */

use Doctrine\DBAL\Exception\RetryableException;
use Phil\EquipmentRental\CountedPiece;
use Phil\EquipmentRental\Equipment;
use Phil\EquipmentRental\Exception\RentalException;
use Phil\EquipmentRental\RentalLine;
use Phil\EquipmentRental\Selection;
use Phil\EquipmentRentalBundle\Tests\Fixture\RentalWorld;

$package = dirname(__DIR__, 2);
$autoload = array_find([$package.'/../../vendor/autoload.php', $package.'/vendor/autoload.php'], static fn (string $file): bool => is_file($file));
$arguments = $_SERVER['argv'] ?? [];

if (null === $autoload || !is_array($arguments) || 4 !== count($arguments)) {
    fwrite(\STDERR, "Usage: php race.php <url> <gesture> <rental>\n");

    exit(2);
}

require $autoload;

[, $url, $gesture, $rental] = array_map(static fn (mixed $argument): string => is_string($argument) ? $argument : '', $arguments);
$world = RentalWorld::again($url);
$span = $world->span('2027-01-05 09:00', '2027-01-05 17:00');

echo 'ready ';
stream_get_contents(\STDIN);

try {
    match ($gesture) {
        'book-all' => $world->desk->book(Selection::of('camera', 4), $span, 'card-1'),
        'book-forward' => $world->desk->book(new Selection([new RentalLine('camera'), new RentalLine('tripod')]), $span, 'card-1'),
        'book-backward' => $world->desk->book(new Selection([new RentalLine('tripod'), new RentalLine('camera')]), $span, 'card-1'),
        'hand-over' => $world->counter->handOver($rental),
        'take-back-one' => $world->counter->takeBack($rental, [new CountedPiece($world->cameras)], seen: 0),
        'settle' => $world->deposits->settle($rental),
        'add-equipment' => $world->catalog->save(new Equipment('extra-'.getmypid(), 'Extra', [$rental])),
        default => throw new LogicException('An unknown gesture: '.$gesture),
    };
    echo 'done';
} catch (RentalException) {
    echo 'refused';
} catch (Throwable $throwable) {
    echo $throwable instanceof RetryableException ? 'retry' : throw $throwable;
}

echo str_repeat(' event', count($world->events->events));
