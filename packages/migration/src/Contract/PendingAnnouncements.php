<?php

declare(strict_types=1);

namespace Phil\Migration\Contract;

use Phil\Migration\Release;

/**
 * Where the announcements of the migrations a failed run leaves in place wait for a run that succeeds. The next attempt
 * may run from another directory or another machine: an implementation keeps them where both can read them.
 */
interface PendingAnnouncements
{
    /**
     * @return array<string, Release> what each migration announces, by its version
     */
    public function all(): array;

    /**
     * Keeps these announcements in place of all those that waited, entirely or not at all; none forgets everything.
     *
     * @param array<string, Release> $releases what each migration announces, by its version
     */
    public function replace(array $releases): void;
}
