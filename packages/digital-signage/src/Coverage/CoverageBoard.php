<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Coverage;

use DateInterval;
use DateTimeImmutable;
use Phil\DigitalSignage\Instants;

/**
 * Who is on duty and which posts lack volunteers: the posts under way, and the posts that start within the look-ahead
 * window, so that a missing place is shown before its shift starts.
 */
final class CoverageBoard
{
    /**
     * @param iterable<Post> $posts
     */
    public static function at(iterable $posts, DateTimeImmutable $now, int $lookAheadMinutes): Coverage
    {
        $horizon = $now->add(new DateInterval(\sprintf('PT%dM', $lookAheadMinutes)));
        $underWay = [];
        $missing = [];

        foreach ($posts as $post) {
            if ($post->isUnderWayAt($now)) {
                $underWay[] = $post;
            }

            if ($post->endsAt > $now && $post->startsAt <= $horizon && 0 < $post->missing()) {
                $missing[] = $post;
            }
        }

        $byTime = static fn (Post $post): array => [$post->startsAt->getTimestamp(), $post->title, $post->id];
        usort($underWay, static fn (Post $a, Post $b): int => $byTime($a) <=> $byTime($b));
        usort($missing, static fn (Post $a, Post $b): int => [!$a->critical, ...$byTime($a)] <=> [!$b->critical, ...$byTime($b)]);

        return new Coverage($underWay, $missing);
    }

    /**
     * The first instant after $now when a post starts, ends or enters the look-ahead window.
     *
     * @param iterable<Post> $posts
     */
    public static function nextChangeAfter(iterable $posts, DateTimeImmutable $now, int $lookAheadMinutes): ?DateTimeImmutable
    {
        $instants = [];

        foreach ($posts as $post) {
            $instants[] = $post->startsAt->sub(new DateInterval(\sprintf('PT%dM', $lookAheadMinutes)));
            $instants[] = $post->startsAt;
            $instants[] = $post->endsAt;
        }

        return Instants::firstAfter($instants, $now);
    }
}
