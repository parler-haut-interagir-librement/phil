<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Application;

use DateInterval;
use DateTimeImmutable;
use Generator;
use Phil\MediaBundle\Application\Contract\DerivedFiles;
use Phil\MediaBundle\Application\Contract\ListingMediaStorage;
use Phil\MediaBundle\Domain\Exception\InvalidMedia;
use Phil\MediaBundle\Domain\Model\Media;
use Phil\MediaBundle\Domain\Repository\DerivedFilesDeletionRepository;
use Phil\MediaBundle\Domain\Repository\MediaRepository;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The purge of what the library no longer needs, run by its schedule or by `phil:media:purge`; run again, it finds
 * nothing left.
 *
 * - **Orphaned derived files**: the deletions `MediaLibrary::delete()` noted and did not finish, tried again once they
 *   are an hour old, so that a deletion under way is left alone. A medium still there drops its deletion: one that
 *   stopped before the record keeps its files.
 * - **Stale public originals**: the copies of the original kept for the public before 0.7, `original-public` and
 *   `original-public-<hash>`, which no version reads any longer, erased from the current version of each medium.
 *   Nothing else is erased. It needs a storage that names its files, `ListingMediaStorage`, as both of the bundle do.
 */
final readonly class MediaPurge
{
    /** How old a deletion noted is before it is retried, in seconds: longer than any deletion under way. */
    public const int GRACE = 3_600;

    /** The deletions retried in one purge, by default. */
    public const int LIMIT = 500;

    /** The names of the public originals before 0.7: the hash is the xxh3 of the declared source type. */
    private const string STALE_ORIGINAL = '/^original-public(?:-[0-9a-f]{16})?$/D';

    /**
     * @param iterable<DerivedFiles> $derivedFiles what other packages derive from a medium
     * @param int<1, max>            $pageSize     the media read at a time
     */
    public function __construct(
        private MediaRepository $media,
        private MediaStorage $storage,
        private DerivedFilesDeletionRepository $deletions,
        private ClockInterface $clock,
        private iterable $derivedFiles = [],
        private ?LoggerInterface $logger = null,
        private int $pageSize = 100,
    ) {
    }

    /**
     * Retries up to `$limit` deletions of derived files, then erases the stale public originals.
     */
    public function purge(int $limit = self::LIMIT): PurgeReport
    {
        [$deleted, $failed] = $this->retryDerivedDeletions($limit);

        $erased = $this->eraseStaleOriginals();

        return new PurgeReport($deleted, $failed, $erased, ...$this->deletions->left($this->pastGrace($this->clock->now())));
    }

    /**
     * @return array{int, int} the media whose derived files were deleted, and those that failed again
     */
    public function retryDerivedDeletions(int $limit = self::LIMIT): array
    {
        if ($limit < 1) {
            throw InvalidMedia::because('A purge retries one deletion or more.');
        }

        $owners = new DerivedFilesOwners($this->derivedFiles);
        $now = $this->clock->now();
        $deleted = 0;
        $failed = 0;

        foreach ($this->deletions->due($this->pastGrace($now), $limit) as $deletion) {
            $mediaId = $deletion->mediaId;

            if ($this->media->get($mediaId) instanceof Media) {
                $this->deletions->done($mediaId);

                continue;
            }

            $failure = $owners->deleteFor($mediaId);

            if ($failure instanceof Throwable) {
                $this->deletions->failed($mediaId, $now, $failure->getMessage());
                $this->logger?->warning('The files derived from the medium {media} were not all deleted; the purge tries again.', ['media' => $mediaId, 'exception' => $failure]);
                ++$failed;

                continue;
            }

            $this->deletions->done($mediaId);
            ++$deleted;
        }

        return [$deleted, $failed];
    }

    /**
     * @return int the stale public originals erased
     */
    public function eraseStaleOriginals(): int
    {
        if (!$this->storage instanceof ListingMediaStorage) {
            $this->logger?->notice('The storage names no files: the stale public originals stay until their medium is deleted.');

            return 0;
        }

        $erased = 0;

        foreach ($this->all() as $media) {
            $folder = \sprintf('formats/%s/%d', $media->id, $media->version());

            foreach ($this->storage->fileNames($folder) as $name) {
                if (1 === preg_match(self::STALE_ORIGINAL, $name)) {
                    $this->storage->deletePrefix($folder.'/'.$name);
                    ++$erased;
                }
            }
        }

        return $erased;
    }

    /**
     * A deletion last tried before this moment is no longer under way.
     */
    private function pastGrace(DateTimeImmutable $now): DateTimeImmutable
    {
        return $now->sub(new DateInterval(\sprintf('PT%dS', self::GRACE)));
    }

    /**
     * Every medium, collection by collection, a page at a time.
     *
     * @return Generator<int, Media>
     */
    private function all(): Generator
    {
        foreach ([null, ...$this->media->collections()] as $collection) {
            $offset = 0;

            do {
                $page = $this->media->inCollection($collection, $this->pageSize, $offset);
                $offset += $this->pageSize;

                yield from $page;
            } while ($this->pageSize === \count($page));
        }
    }
}
