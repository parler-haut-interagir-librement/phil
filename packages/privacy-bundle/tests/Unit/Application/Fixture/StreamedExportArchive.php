<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Application\Fixture;

use DateTimeImmutable;
use LogicException;
use Override;
use Phil\PrivacyBundle\Application\Contract\StreamingExportArchive;

/**
 * An archive in memory that takes an export piece by piece only.
 */
final class StreamedExportArchive implements StreamingExportArchive
{
    /** @var array<string, array{list<string>, DateTimeImmutable}> */
    public array $files = [];

    #[Override]
    public function write(string $reference, iterable $pieces, DateTimeImmutable $expiresAt): void
    {
        $written = [];

        foreach ($pieces as $piece) {
            $written[] = $piece;
        }

        $this->files[$reference] = [$written, $expiresAt];
    }

    #[Override]
    public function read(string $reference): ?iterable
    {
        return $this->files[$reference][0] ?? null;
    }

    #[Override]
    public function put(string $reference, string $content, DateTimeImmutable $expiresAt): void
    {
        throw new LogicException('An archive that streams is not given a whole export.');
    }

    #[Override]
    public function get(string $reference): ?string
    {
        return isset($this->files[$reference]) ? implode('', $this->files[$reference][0]) : null;
    }

    #[Override]
    public function purgeExpired(DateTimeImmutable $now): int
    {
        return 0;
    }
}
