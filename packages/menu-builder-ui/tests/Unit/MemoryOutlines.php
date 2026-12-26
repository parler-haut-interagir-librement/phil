<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Unit;

use DateTimeImmutable;
use Override;
use Phil\MenuBuilderUi\Domain\Exception\MenuConflict;
use Phil\MenuBuilderUi\Domain\Model\StoredOutline;
use Phil\MenuBuilderUi\Domain\Repository\OutlineRepository;
use Phil\MenuBuilderUi\Domain\ValueObject\MenuOutline;

/**
 * The outlines in memory, with the conflicts of the real ones.
 */
final class MemoryOutlines implements OutlineRepository
{
    /** @var array<string, StoredOutline> */
    public array $rows = [];

    public function put(string $menu, ?string $json, int $revision = 1): self
    {
        $this->rows[$menu] = new StoredOutline($menu, $json, $revision, new DateTimeImmutable('2026-12-25 12:00:00'));

        return $this;
    }

    #[Override]
    public function find(string $menu): ?StoredOutline
    {
        return $this->rows[$menu] ?? null;
    }

    #[Override]
    public function write(string $menu, ?MenuOutline $outline, int $revision, DateTimeImmutable $at): int
    {
        if (($this->find($menu)?->revision() ?? 0) !== $revision) {
            throw MenuConflict::on($menu);
        }

        $this->rows[$menu] = new StoredOutline($menu, $outline?->toJson(), $revision + 1, $at);

        return $revision + 1;
    }
}
