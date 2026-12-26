<?php

declare(strict_types=1);

/*
 * Any bytes read as sessions in one room plan: the shortages lie where more rooms are needed than planned, each names
 * a session it meets, and the time a room is taken lies between its longest engagement and the sum of them all.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\BookingBundle\Domain\Planning\RoomOccupancy;
use Phil\BookingBundle\Domain\Planning\RoomShortage;
use Phil\Reservation\Booking;
use Phil\Reservation\Interval;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$zone = new DateTimeZone('America/Toronto');
$day = new DateTimeImmutable('2026-12-12 08:00', $zone)->getTimestamp();

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($zone, $day): void {
    if ('' === $input) {
        return;
    }

    $rooms = ord($input[0]) % 4;
    $sessions = [];

    // Three bytes a session: a start and a length in five-minute steps, and the rooms it holds.
    foreach (str_split(substr($input, 1, 96), 3) as $index => $bytes) {
        if (3 !== strlen($bytes)) {
            break;
        }

        $from = $day + ord($bytes[0]) * 300;
        $sessions[] = new Booking('s'.$index, Interval::ofTimestamps($from, $from + (ord($bytes[1]) % 48 + 1) * 300, $zone), ord($bytes[2]) % 3 + 1);
    }

    $needed = RoomShortage::needed($sessions);
    $shortages = new RoomShortage($rooms)->find($sessions);

    if (($needed > $rooms) !== ([] !== $shortages)) {
        throw new LogicException('A shortage was reported where the rooms suffice, or missed where they do not.');
    }

    $previousEnd = \PHP_INT_MIN;

    foreach ($shortages as $shortage) {
        if ($shortage->missing < 1 || $shortage->missing > $needed - $rooms || [] === $shortage->sessions || $shortage->span->from <= $previousEnd) {
            throw new LogicException('A shortage lacks no room, lacks more than the peak, names no session or touches the one before.');
        }

        $previousEnd = $shortage->span->until;
    }

    $time = RoomOccupancy::of(['room' => $sessions])[0];
    $lengths = array_map(static fn (Booking $session): int => $session->interval->seconds(), $sessions);

    if ([] !== $lengths && ($time->seconds < max($lengths) || $time->seconds > array_sum($lengths))) {
        throw new LogicException('A room is taken less than its longest engagement or more than all of them.');
    }
});
