<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Tests\Support;

use DateTimeImmutable;
use Phil\DigitalSignage\Coverage\Post;
use Phil\DigitalSignage\Programme\Talk;

/**
 * Talks and posts of 2026-07-04, by their hours in UTC.
 */
final class Make
{
    public static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-07-04T'.$time.':00+00:00');
    }

    public static function talk(string $id, string $room, string $from, string $to, string $title = ''): Talk
    {
        return new Talk($id, '' === $title ? 'Talk '.$id : $title, $room, self::at($from), self::at($to));
    }

    /**
     * @param list<string> $onDuty
     */
    public static function post(string $id, string $from, string $to, int $capacity = 2, int $filled = 2, bool $critical = false, array $onDuty = []): Post
    {
        return new Post($id, 'Post '.$id, self::at($from), self::at($to), $capacity, $filled, $critical, '', $onDuty);
    }
}
