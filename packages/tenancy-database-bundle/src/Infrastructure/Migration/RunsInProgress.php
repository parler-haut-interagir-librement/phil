<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Infrastructure\Migration;

use Closure;

/**
 * The runs of {@see MigrationRunner} in progress in this process, each by the stop of its running migrations.
 *
 * A run stops its migrations in its own `finally`, and removes its stop from here there: nothing of a run outlives it,
 * in a worker that serves run after run as in a console that serves one. A fatal error runs neither `finally` nor the
 * destructors of the processes: the one shutdown function of the process, registered when the first run starts, stops
 * the runs still here.
 *
 * @internal
 */
final class RunsInProgress
{
    /**
     * @var array<int, Closure():void>
     */
    private static array $stops = [];

    private static bool $guarded = false;

    /**
     * @param Closure():void $stop
     *
     * @return int the run, to {@see self::end()}
     */
    public static function begin(Closure $stop): int
    {
        if (!self::$guarded) {
            self::$guarded = true;
            register_shutdown_function(self::stopAll(...));
        }

        $run = spl_object_id($stop);
        self::$stops[$run] = $stop;

        return $run;
    }

    public static function end(int $run): void
    {
        unset(self::$stops[$run]);
    }

    /**
     * The runs that have begun and not ended.
     */
    public static function count(): int
    {
        return \count(self::$stops);
    }

    /**
     * Stops every run still in progress: at shutdown, after a fatal error.
     */
    public static function stopAll(): void
    {
        $stops = self::$stops;
        self::$stops = [];

        foreach ($stops as $stop) {
            $stop();
        }
    }
}
