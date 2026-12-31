<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Fixtures;

use DateTimeImmutable;
use Override;
use Phil\MediaBundle\Domain\Repository\DerivedFilesDeletionRepository;

/**
 * The deletions of another repository, each call noted by its method and medium.
 */
final class RecordingDeletions implements DerivedFilesDeletionRepository
{
    /** @var list<array{string, string}> */
    public array $calls = [];

    public function __construct(
        private readonly DerivedFilesDeletionRepository $deletions,
    ) {
    }

    #[Override]
    public function request(string $mediaId, DateTimeImmutable $at): void
    {
        $this->calls[] = ['request', $mediaId];
        $this->deletions->request($mediaId, $at);
    }

    #[Override]
    public function failed(string $mediaId, DateTimeImmutable $at, string $failure): void
    {
        $this->calls[] = ['failed', $mediaId];
        $this->deletions->failed($mediaId, $at, $failure);
    }

    #[Override]
    public function done(string $mediaId): void
    {
        $this->calls[] = ['done', $mediaId];
        $this->deletions->done($mediaId);
    }

    #[Override]
    public function due(DateTimeImmutable $before, int $limit): array
    {
        return $this->deletions->due($before, $limit);
    }

    #[Override]
    public function left(DateTimeImmutable $before): array
    {
        return $this->deletions->left($before);
    }
}
