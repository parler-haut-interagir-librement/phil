<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Internal;

use Closure;
use Phil\ContentArchive\Exception\InvalidArchive;
use Phil\ContentArchive\Limits;
use ZipArchive;

/**
 * The files of a ZIP archive, through a temporary file removed at once; nothing is ever extracted under a name the
 * archive chose.
 *
 * @internal
 */
final readonly class ZipFile
{
    /** What the systems add when a person zips the folder again, and any folder. */
    private const string NOISE = '~(?:^|/)(?:__MACOSX/.*|\.DS_Store|Thumbs\.db|desktop\.ini)$|/$~D';

    /** The media types already compressed, stored as they are. */
    private const string STORED = '~\.(?:avif|gif|jpe?g|png|webp|mp3|mp4|m4a|ogg|opus|webm|zip|docx|xlsx|pptx|epub|woff2)$~D';

    public function __construct(
        private Limits $limits,
    ) {
    }

    /**
     * @param array<string, string> $files the bytes of each, by name
     */
    public function write(array $files, int $time): string
    {
        $this->count(\count($files));
        $this->measure(array_map(\strlen(...), $files));

        return $this->temporary(function (string $path) use ($files, $time): string {
            $zip = new ZipArchive();

            if (true !== $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE)) {
                throw InvalidArchive::because('The archive cannot be created.');
            }

            foreach ($files as $name => $bytes) {
                if (!$zip->addFromString($name, $bytes) || !$zip->setMtimeName($name, $time) || !$zip->setCompressionName($name, 1 === preg_match(self::STORED, $name) ? ZipArchive::CM_STORE : ZipArchive::CM_DEFLATE)) {
                    throw InvalidArchive::because(\sprintf('The file "%s" cannot be added to the archive.', $name));
                }
            }

            if (!$zip->close() || false === $written = file_get_contents($path)) {
                throw InvalidArchive::because('The archive cannot be written.');
            }

            if (\strlen($written) > $this->limits->archiveBytes) {
                throw InvalidArchive::because(\sprintf('The archive is larger than %d bytes.', $this->limits->archiveBytes));
            }

            return $written;
        });
    }

    /**
     * The bytes of each file, by name; what a system adds to a folder is left out, and one folder around everything is
     * looked through.
     *
     * @return array<string, string>
     */
    public function read(string $bytes): array
    {
        if (\strlen($bytes) > $this->limits->archiveBytes) {
            throw InvalidArchive::because(\sprintf('The archive is larger than %d bytes.', $this->limits->archiveBytes));
        }

        return $this->temporary(function (string $path) use ($bytes): array {
            if (\strlen($bytes) !== file_put_contents($path, $bytes)) {
                throw InvalidArchive::because('The archive cannot be copied to a temporary file.');
            }

            $zip = new ZipArchive();

            if (true !== $zip->open($path, ZipArchive::RDONLY)) {
                throw InvalidArchive::because('The file is not a ZIP archive.');
            }

            return $this->entries($zip);
        });
    }

    /**
     * @return array<string, string>
     */
    private function entries(ZipArchive $zip): array
    {
        $this->count($zip->numFiles);
        $sizes = [];
        $entries = [];

        for ($position = 0; $position < $zip->numFiles; ++$position) {
            $stat = $zip->statIndex($position);

            if (false === $stat) {
                throw InvalidArchive::because(\sprintf('The entry %d of the archive cannot be read.', $position));
            }

            $name = $stat['name'];

            if (1 === preg_match(self::NOISE, $name)) {
                continue;
            }

            if (isset($sizes[$name])) {
                throw InvalidArchive::because('The archive holds two files of the same name.');
            }

            $entries[] = [$name, $position];
            $sizes[$name] = $stat['size'];
        }

        $this->measure($sizes);
        $folder = $this->folder(array_column($entries, 0));
        $files = [];

        foreach ($entries as [$name, $position]) {
            $files[substr($name, \strlen($folder))] = $this->entry($zip, $position, $sizes[$name]);
        }

        return $files;
    }

    /**
     * Never more bytes than the entry declares. One that holds fewer, or that does not match its checksum, is refused; one
     * that holds more is cut, which its SHA-256 in the manifest tells.
     */
    private function entry(ZipArchive $zip, int $position, int $size): string
    {
        // A wrong checksum gives a warning beside the false.
        set_error_handler(static fn (): bool => true);
        $bytes = $zip->getFromIndex($position);
        restore_error_handler();

        if (false === $bytes || \strlen($bytes) !== $size) {
            throw InvalidArchive::because(\sprintf('The entry %d of the archive cannot be read.', $position));
        }

        return $bytes;
    }

    /**
     * The folder a person zipped with its content, `my-archive/`, or an empty text.
     *
     * @param list<string> $names
     */
    private function folder(array $names): string
    {
        if ([] === $names || \in_array(EntryNames::MANIFEST, $names, true)) {
            return '';
        }

        $folder = explode('/', $names[0])[0].'/';

        return array_all($names, static fn (string $name): bool => str_starts_with($name, $folder)) ? $folder : '';
    }

    private function count(int $files): void
    {
        if ($files > $this->limits->entries) {
            throw InvalidArchive::because(\sprintf('The archive holds more than %d files.', $this->limits->entries));
        }
    }

    /**
     * @param array<array-key, int> $sizes by name
     */
    private function measure(array $sizes): void
    {
        $total = 0;

        foreach ($sizes as $name => $size) {
            $total += $size + \strlen((string) $name);

            // A ZIP64 size past the largest integer of PHP is negative, and would make room for the others.
            if ($size < 0 || $size > $this->limits->entryBytes) {
                throw InvalidArchive::because(\sprintf('A file of the archive is larger than %d bytes.', $this->limits->entryBytes));
            }

            if ($total > $this->limits->totalBytes) {
                throw InvalidArchive::because(\sprintf('The files of the archive are larger than %d bytes.', $this->limits->totalBytes));
            }
        }
    }

    /**
     * @template T
     *
     * @param Closure(string): T $use
     *
     * @return T
     */
    private function temporary(Closure $use): mixed
    {
        $path = tempnam(sys_get_temp_dir(), 'phil-archive');

        if (false === $path) {
            throw InvalidArchive::because('No temporary file can be created.');
        }

        try {
            return $use($path);
        } finally {
            @unlink($path);
        }
    }
}
