<?php

declare(strict_types=1);

namespace Phil\TextDiff;

use Phil\TextDiff\Exception\UnresolvedConflict;

/**
 * A three-way merge: two texts that both come from the same base, cut into stretches in reading order, each taken from
 * the base, from one side, or left as a conflict between the two.
 */
final readonly class Merge
{
    /**
     * @param list<MergeChunk> $chunks
     */
    public function __construct(
        public array $chunks,
        public Tokenizer $tokenizer,
    ) {
    }

    /**
     * Whether the two sides never changed the same stretch of the base in different ways.
     */
    public function isClean(): bool
    {
        return [] === $this->conflicts();
    }

    /**
     * @return list<MergeChunk>
     */
    public function conflicts(): array
    {
        return array_values(array_filter($this->chunks, static fn (MergeChunk $chunk): bool => MergeChunkKind::Conflict === $chunk->kind));
    }

    /**
     * The merged text.
     *
     * @throws UnresolvedConflict when the two sides changed the same stretch in different ways
     */
    public function text(): string
    {
        return $this->resolve(fn (): never => throw UnresolvedConflict::in($this));
    }

    /**
     * The merged text, each conflict replaced by what `$resolver` writes for it: one side, both, or conflict markers.
     *
     * @param callable(MergeChunk): string $resolver
     */
    public function resolve(callable $resolver): string
    {
        $text = '';

        foreach ($this->chunks as $chunk) {
            $text .= $chunk->merged() ?? $resolver($chunk);
        }

        return $text;
    }
}
