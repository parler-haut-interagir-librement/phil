<?php

declare(strict_types=1);

namespace Phil\TextDiff;

/**
 * One stretch of a three-way merge: the text of the base, and what each side made of it.
 */
final readonly class MergeChunk
{
    public function __construct(
        public MergeChunkKind $kind,
        public string $base,
        public string $ours,
        public string $theirs,
    ) {
    }

    /**
     * The text the merge keeps for this stretch, or null for a conflict, which only the caller can settle.
     */
    public function merged(): ?string
    {
        return match ($this->kind) {
            MergeChunkKind::Unchanged => $this->base,
            MergeChunkKind::Ours, MergeChunkKind::Both => $this->ours,
            MergeChunkKind::Theirs => $this->theirs,
            MergeChunkKind::Conflict => null,
        };
    }
}
