<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Infrastructure\Export;

use InvalidArgumentException;
use Override;
use Phil\AuditBundle\Application\Exception\ExportFailed;
use Phil\AuditBundle\Domain\Contract\FactExporter;
use Phil\AuditBundle\Domain\Export\ExportedFact;

/**
 * Facts appended to a file, one JSON object per line, each batch in one locked write: what a log shipper tails and
 * sends on to a dashboard. A `php://` stream — `php://stdout` for a container's log — is written without the lock,
 * which only a file takes.
 *
 * The file is created with `$mode` — the owner's alone by default, `0640` for a collector that reads it through its
 * group —, never with what the process's umask leaves. A file found open to more than `$mode`, as a rotation may
 * recreate it, is not written to: its batch fails, and the feed sends it again once the mode is fixed.
 */
final readonly class JsonLinesFactExporter implements FactExporter
{
    public const array MODES = [0o600, 0o640, 0o660];

    public function __construct(
        private string $file,
        private int $mode = 0o600,
    ) {
        if (!\in_array($mode, self::MODES, true)) {
            throw new InvalidArgumentException(\sprintf('The facts file is created 0600, 0640 or 0660, not %04o.', $mode));
        }
    }

    #[Override]
    public function export(array $facts): void
    {
        $lines = '';

        foreach ($facts as $fact) {
            $lines .= self::line($fact)."\n";
        }

        if (!str_starts_with($this->file, 'php://')) {
            $this->append($lines, \count($facts));

            return;
        }

        if (false === @file_put_contents($this->file, $lines, \FILE_APPEND)) {
            throw $this->failed(\count($facts));
        }
    }

    /**
     * One fact as the line it is written as, without its line break.
     */
    public static function line(ExportedFact $fact): string
    {
        return json_encode($fact->toArray(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }

    private function append(string $lines, int $count): void
    {
        // The mode is set as the file is created: a chmod afterwards leaves a moment in which another account opens
        // the file, and an open file stays readable whatever its mode becomes.
        $umask = umask(0o777 & ~$this->mode);

        try {
            $handle = @fopen($this->file, 'a');
        } finally {
            umask($umask);
        }

        if (false === $handle) {
            throw $this->failed($count);
        }

        try {
            $stat = flock($handle, \LOCK_EX) ? fstat($handle) : false;

            if (false === $stat) {
                throw $this->failed($count);
            }

            if (0 !== ($stat['mode'] & 0o077 & ~$this->mode)) {
                throw ExportFailed::because(\sprintf('%d fact(s) were not appended to %s, open to more than %04o: %04o.', $count, $this->file, $this->mode, $stat['mode'] & 0o777));
            }

            if (\strlen($lines) !== fwrite($handle, $lines)) {
                throw $this->failed($count);
            }
        } finally {
            fclose($handle);
        }
    }

    private function failed(int $count): ExportFailed
    {
        return ExportFailed::because(\sprintf('%d fact(s) could not be appended to %s.', $count, $this->file));
    }
}
