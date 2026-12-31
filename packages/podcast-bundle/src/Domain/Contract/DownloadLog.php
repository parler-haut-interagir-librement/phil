<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\Contract;

/**
 * Where the downloads are counted. A day is a UTC date, `2027-04-10`.
 */
interface DownloadLog
{
    /**
     * Counts a download, once per digest, episode and day.
     *
     * @return bool whether it was counted
     */
    public function count(string $episode, string $day, string $digest): bool;

    /**
     * Keeps what another host counted that day, in place of what was kept so for that day; the downloads counted here
     * are left as they are, and both are added in the totals.
     */
    public function carryOver(string $episode, string $day, int $total): void;

    /**
     * @param list<string> $episodes
     *
     * @return array<string, int> by episode; one never downloaded is left out
     */
    public function totals(array $episodes): array;

    /**
     * @return array<string, int> by day, both ends included; a day without a download is left out
     */
    public function daily(string $episode, string $from, string $to): array;

    /**
     * Deletes the digests of the days before this one; the counts stay.
     *
     * @return int how many
     */
    public function purge(string $before): int;

    /**
     * Deletes the counts and the digests of an episode.
     */
    public function forget(string $episode): void;
}
