<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use Override;
use Phil\AuditBundle\Domain\Chain\Anchor;
use Phil\AuditBundle\Domain\Contract\AnchorReader;
use Phil\AuditBundle\Domain\Contract\AnchorWriter;

/**
 * Anchors in memory, written and read back.
 */
final class InMemoryAnchors implements AnchorReader, AnchorWriter
{
    /** @var array<string, list<Anchor>> */
    public array $anchors = [];

    #[Override]
    public function write(string $segment, DateTimeImmutable $periodEnd, string $firstHash, string $headHash): void
    {
        $this->anchors[$segment][] = new Anchor($segment, $periodEnd, $firstHash, $headHash);
    }

    #[Override]
    public function anchors(string $segment): array
    {
        return $this->anchors[$segment] ?? [];
    }
}
