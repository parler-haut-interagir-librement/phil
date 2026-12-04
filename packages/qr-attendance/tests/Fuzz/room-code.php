<?php

declare(strict_types=1);

/*
 * The room code reader on texts nobody wrote: each is read as invalid, as nobody holds the key the target reads with;
 * the code of the current window, altered by the input appended to it, is read as invalid too unless the input is
 * empty.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\Checkin\CheckpointId;
use Phil\QrAttendance\Room\RoomCodes;
use Phil\QrAttendance\Room\RoomCodeStatus;
use Phil\QrAttendance\Room\RoomKey;
use Psr\Clock\ClockInterface;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$clock = new class implements ClockInterface {
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('@3000015');
    }
};
$codes = new RoomCodes([RoomKey::of('r1', str_repeat('s', 32))], $clock);
$current = $codes->current(CheckpointId::of('session.42'))->value;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($codes, $current): void {
    if ($input !== $current && RoomCodeStatus::Invalid !== $codes->verify($input)->status) {
        throw new LogicException('A text nobody signed was read as a room code.');
    }

    if ('' !== $input && RoomCodeStatus::Invalid !== $codes->verify($current.$input)->status) {
        throw new LogicException('An altered room code was read.');
    }
});
