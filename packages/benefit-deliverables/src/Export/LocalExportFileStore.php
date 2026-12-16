<?php

declare(strict_types=1);

namespace Phil\BenefitDeliverables\Export;

use DateTimeImmutable;
use Override;
use Phil\BenefitDeliverables\Contract\ExportFileStore;
use Phil\BenefitDeliverables\Exception\ExportRefused;
use Phil\BenefitDeliverables\Exception\InvalidDeliverable;
use Throwable;

/**
 * The export files in a directory of the server, `<id>.csv`, readable by the owner only (`0600`), written to a
 * temporary file of the same directory, `<id>.` and random letters and digits, then renamed, so that a reader never
 * sees half a file. A temporary file left by a process stopped halfway is erased with the files by
 * `eraseWrittenBefore()`, as is one named `export-…` by a version before 0.2.0.
 *
 * The directory must stay out of the web root: a file is handed out through a signed link, never served as is.
 */
final readonly class LocalExportFileStore implements ExportFileStore
{
    /**
     * A file of the store: an export, a temporary file named after its export, or a temporary file of a version before
     * 0.2.0, which names none. The letters and digits are those `tempnam()` adds, more or fewer by system.
     */
    private const string FILE = '/^(?:(?<id>'.ExportRecord::ID.')\.[A-Za-z0-9]+|export-[A-Za-z0-9]+)$/D';

    public function __construct(
        private string $directory,
    ) {
    }

    #[Override]
    public function write(string $id, callable $writer): void
    {
        $path = $this->path($id);

        if (!is_dir($this->directory) || !is_writable($this->directory)) {
            throw ExportRefused::storage(\sprintf('the directory "%s" is not a writable directory.', $this->directory));
        }

        // tempnam() creates the file with the mode 0600, in the directory given when it exists.
        $temporary = tempnam($this->directory, $id.'.');

        if (false === $temporary) {
            throw ExportRefused::storage('no temporary file could be created.');
        }

        try {
            $stream = fopen($temporary, 'w');

            if (false === $stream) {
                throw ExportRefused::storage('the temporary file could not be opened.');
            }

            try {
                $writer($stream);
            } finally {
                fclose($stream);
            }

            if (!chmod($temporary, 0o600) || !rename($temporary, $path)) {
                throw ExportRefused::storage('the file could not be put in place.');
            }
        } catch (Throwable $throwable) {
            if (is_file($temporary)) {
                unlink($temporary);
            }

            throw $throwable;
        }
    }

    #[Override]
    public function open(string $id): mixed
    {
        $path = $this->path($id);

        if (!is_file($path)) {
            return null;
        }

        $stream = fopen($path, 'r');

        return false === $stream ? null : $stream;
    }

    #[Override]
    public function delete(string $id): void
    {
        $path = $this->path($id);

        if (is_file($path)) {
            unlink($path);
        }

        // Only a file still there failed: one erased meanwhile by another process is gone all the same.
        if (is_file($path)) {
            throw ExportRefused::storage('the file could not be erased.');
        }
    }

    #[Override]
    public function eraseWrittenBefore(DateTimeImmutable $before, int $limit): array
    {
        $names = is_dir($this->directory) ? scandir($this->directory, \SCANDIR_SORT_NONE) : false;

        if (false === $names) {
            throw ExportRefused::storage(\sprintf('the directory "%s" cannot be read.', $this->directory));
        }

        $erased = [];
        $count = 0;

        if ($limit < 1) {
            return [];
        }

        foreach ($names as $name) {
            if (1 !== preg_match(self::FILE, $name, $match, \PREG_UNMATCHED_AS_NULL)) {
                continue;
            }

            $path = $this->directory.'/'.$name;
            // False for a file erased meanwhile by another process: nothing is left to erase.
            $writtenAt = filemtime($path);

            if (false === $writtenAt || $writtenAt >= $before->getTimestamp()) {
                continue;
            }

            unlink($path);

            if (is_file($path)) {
                throw ExportRefused::storage('the file could not be erased.');
            }

            if (isset($match['id'])) {
                $erased[$match['id']] = $match['id'];
            }

            if (++$count >= $limit) {
                break;
            }
        }

        return array_values($erased);
    }

    private function path(string $id): string
    {
        if (!ExportRecord::isId($id)) {
            throw InvalidDeliverable::because('An export is identified by a lower-case UUID, or 32 lower-case hexadecimal digits.');
        }

        // A directory given with its trailing slash makes a double slash, which names the same file.
        return $this->directory.'/'.$id.'.csv';
    }
}
