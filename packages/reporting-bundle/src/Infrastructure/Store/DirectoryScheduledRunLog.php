<?php

declare(strict_types=1);

namespace Phil\ReportingBundle\Infrastructure\Store;

use Closure;
use DateTimeImmutable;
use Override;
use Phil\ReportingBundle\Application\Contract\ScheduledRunLog;
use Phil\ReportingBundle\Domain\ValueObject\Period;
use RuntimeException;

/**
 * The last run of each schedule in a file of its own, named by the SHA-256 of the schedule's name, in a directory
 * readable by its owner only. A claim or a release holds an exclusive `flock()` on the file while it reads and writes
 * it, so that of two workers on the same directory only one claims a run. Workers on several hosts share the
 * directory, as they share the jobs and the exports. A file of the directory that is a link, or anything but a regular
 * file, is refused rather than written.
 */
final readonly class DirectoryScheduledRunLog implements ScheduledRunLog
{
    private PrivateDirectory $directory;

    public function __construct(
        private string $path,
        bool $tightenOpenDirectory = true,
    ) {
        $this->directory = new PrivateDirectory($path, '.run', $tightenOpenDirectory);
    }

    #[Override]
    public function claim(string $schedule, Period $period, ?DateTimeImmutable $dueAt = null): bool
    {
        $key = ScheduledRunKey::of($period, $dueAt);

        return $key !== $this->rewrite($schedule, static fn (string $last): ?string => $last === $key ? null : $key);
    }

    #[Override]
    public function release(string $schedule, Period $period, ?DateTimeImmutable $dueAt = null): void
    {
        $key = ScheduledRunKey::of($period, $dueAt);

        $this->rewrite($schedule, static fn (string $last): ?string => $last === $key ? '' : null);
    }

    /**
     * Reads the schedule's file under an exclusive lock, replaces its content with what the step gives for it, or
     * leaves it when the step gives null, and gives back the content read.
     *
     * @param Closure(string): ?string $step
     */
    private function rewrite(string $schedule, Closure $step): string
    {
        $this->directory->prepare();
        $file = $this->path.'/'.hash('sha256', $schedule).'.run';
        // fopen() follows a symbolic link, creating its target, and a hard link shares its target: either one, planted
        // while the directory was open to other users, would have the run written to a file out of the directory.
        // Narrowed to its owner by prepare(), the directory no longer changes between this check and the opening.
        clearstatcache(true, $file);
        $links = @lstat($file);

        if (false !== $links && ('file' !== filetype($file) || 1 !== $links['nlink'])) {
            throw new RuntimeException(\sprintf('The run of the schedule "%s" is not noted in "%s": it is not a regular file of the directory with no other link.', $schedule, $file));
        }

        $handle = @fopen($file, 'c+');

        if (false === $handle) {
            throw new RuntimeException(\sprintf('The run of the schedule "%s" cannot be noted in "%s".', $schedule, $file));
        }

        try {
            flock($handle, \LOCK_EX);
            $last = (string) stream_get_contents($handle);
            $content = $step($last);

            if (null !== $content) {
                ftruncate($handle, 0);
                rewind($handle);

                if (\strlen($content) !== fwrite($handle, $content)) {
                    throw new RuntimeException(\sprintf('The run of the schedule "%s" cannot be written to "%s".', $schedule, $file));
                }
            }
        } finally {
            fclose($handle);
        }

        return $last;
    }
}
