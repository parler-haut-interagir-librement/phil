<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Application;

use Phil\PressKitBundle\Application\Contract\KitFiles;
use Phil\PressKitBundle\Application\Exception\ArchiveFailed;
use Phil\PressKitBundle\Domain\Logo;
use Phil\PressKitBundle\Domain\Photo;
use ZipArchive;

/**
 * The whole kit in one ZIP file, for a journalist to download: `press-kit.md`, each release out of embargo under
 * `releases/`, the logos under `logos/`, named after their variant, the photos under `photos/` and the portraits under
 * `team/`, each numbered in the order of the page. A medium that is gone is left out.
 *
 * Past the size allowed, the archive is refused rather than cut: on the known sizes before any file is read, then on
 * those read, since an image may be served converted. One file at a time is held in memory.
 */
final readonly class PressKitArchive
{
    public const int DEFAULT_MAX_BYTES = 104_857_600;

    public function __construct(
        private KitFiles $files,
        private PressKitText $text = new PressKitText(),
        private int $maxBytes = self::DEFAULT_MAX_BYTES,
    ) {
    }

    /**
     * Writes the archive of the kit at this path, replacing any file there.
     *
     * @throws ArchiveFailed
     */
    public function write(ShownPressKit $shown, string $path): void
    {
        $kit = $shown->kit;
        $entries = [
            ...array_map(static fn (Logo $logo, int $index): array => [$logo->medium, \sprintf('logos/%02d-%s-', $index + 1, $logo->variant->value)], $kit->logos, array_keys($kit->logos)),
            ...array_map(static fn (Photo $photo, int $index): array => [$photo->medium, \sprintf('photos/%02d-', $index + 1)], $kit->photos, array_keys($kit->photos)),
        ];

        foreach ($kit->biographies as $index => $biography) {
            if (null !== $biography->portrait) {
                $entries[] = [$biography->portrait, \sprintf('team/%02d-', $index + 1)];
            }
        }

        if (array_sum(array_map(fn (array $entry): int => $this->files->describe($entry[0])->bytes ?? 0, $entries)) > $this->maxBytes) {
            throw ArchiveFailed::tooLarge($kit->key, $this->maxBytes);
        }

        $files = [];
        $temporary = [];
        $bytes = 0;

        try {
            foreach ($entries as [$medium, $prefix]) {
                $file = $this->files->file($medium);

                if (!$file instanceof KitFile) {
                    continue;
                }

                $bytes += \strlen($file->contents);

                if ($bytes > $this->maxBytes) {
                    throw ArchiveFailed::tooLarge($kit->key, $this->maxBytes);
                }

                $name = $prefix.$file->safeName();
                $files[$name] = $medium;
                $temporary[$name] = $this->kept($file->contents);
                unset($file);
            }

            $this->zip($shown, $path, $files, $temporary);
        } finally {
            array_map(unlink(...), $temporary);
        }
    }

    /**
     * @param array<string, string> $files     the medium of each file, by its name in the archive
     * @param array<string, string> $temporary the path of each file, by its name in the archive
     *
     * @throws ArchiveFailed
     */
    private function zip(ShownPressKit $shown, string $path, array $files, array $temporary): void
    {
        $zip = new ZipArchive();

        if (true !== $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE)) {
            throw ArchiveFailed::unwritable($path);
        }

        $zip->addFromString('press-kit.md', $this->text->kit($shown, $files));

        foreach ($shown->releases as $release) {
            $zip->addFromString(PressKitText::releaseFile($release), $this->text->release($release));
        }

        // The archive reads them when it closes.
        foreach ($temporary as $name => $file) {
            $zip->addFile($file, $name);
        }

        if (!@$zip->close()) {
            throw ArchiveFailed::unwritable($path);
        }
    }

    /**
     * @throws ArchiveFailed
     */
    private function kept(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'phil-press-kit-');

        if (false === $path || \strlen($contents) !== file_put_contents($path, $contents)) {
            throw ArchiveFailed::unwritable(sys_get_temp_dir());
        }

        return $path;
    }
}
