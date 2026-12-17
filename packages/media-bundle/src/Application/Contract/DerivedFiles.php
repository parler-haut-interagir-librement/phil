<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Application\Contract;

/**
 * Files another package derives from a medium and keeps itself — the renditions of an audio file and its waveform,
 * say —: `MediaLibrary::delete()` deletes them with the medium, after its record. A job that saves one asks whether
 * the medium is still there after saving it, and deletes what it saved when it is not: the files never outlive the
 * medium. A deletion that throws is retried by `MediaPurge`, so it must be harmless when called again. A service that
 * implements it is tagged `phil_media.derived_files` by autoconfiguration.
 */
interface DerivedFiles
{
    public const string TAG = 'phil_media.derived_files';

    /**
     * Deletes what is kept for the medium; nothing kept is no error.
     */
    public function deleteFor(string $mediaId): void;
}
