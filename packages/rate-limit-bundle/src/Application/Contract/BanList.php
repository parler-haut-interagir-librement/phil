<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Application\Contract;

use RuntimeException;

/**
 * The keys banned for a while, kept where every server of the application reads them.
 */
interface BanList
{
    /**
     * @param string $key 1 to 200 bytes, never a raw address nor an identifier in clear
     *
     * @return int the seconds left on the key's ban, 0 when it is not banned
     *
     * @throws RuntimeException when the ban could not be read
     */
    public function secondsLeft(string $key): int;

    /**
     * Bans the key for `$seconds`, from now: a ban already running is replaced.
     *
     * @param int $seconds one or more
     *
     * @throws RuntimeException when the ban could not be kept
     */
    public function ban(string $key, int $seconds): void;
}
