<?php

declare(strict_types=1);

namespace Phil\TextDiff;

/**
 * The diff3 merge of Khanna, Kunal and Pierce (« A Formal Investigation of Diff3 », 2007): each side compared with the
 * base, then the base walked through, stretches that both sides keep where they are taken as they are, and what lies
 * between two of them settled by which side changed it.
 *
 * @internal
 */
final readonly class Merger
{
    public function __construct(
        private Myers $myers,
    ) {
    }

    /**
     * @param list<string> $base
     * @param list<string> $ours
     * @param list<string> $theirs
     *
     * @return list<MergeChunk>
     */
    public function merge(array $base, array $ours, array $theirs): array
    {
        $inOurs = $this->myers->matches($base, $ours);
        $inTheirs = $this->myers->matches($base, $theirs);
        // The base positions both sides keep, in order. `$next` points at the first one not yet walked past: a kept
        // stretch consumes exactly its own positions, and what lies between two stretches holds none.
        $keptByBoth = array_keys(array_intersect_key($inOurs, $inTheirs));
        $next = 0;
        $chunks = [];
        $baseAt = 0;
        $oursAt = 0;
        $theirsAt = 0;

        while (true) {
            $kept = 0;

            while (($inOurs[$baseAt + $kept] ?? null) === $oursAt + $kept && ($inTheirs[$baseAt + $kept] ?? null) === $theirsAt + $kept) {
                ++$kept;
            }

            if ($kept > 0) {
                $chunks[] = $this->chunk(\array_slice($base, $baseAt, $kept), \array_slice($ours, $oursAt, $kept), \array_slice($theirs, $theirsAt, $kept));
                $baseAt += $kept;
                $oursAt += $kept;
                $theirsAt += $kept;
                $next += $kept;

                continue;
            }

            $position = $keptByBoth[$next] ?? null;

            if (null === $position) {
                if ($baseAt < \count($base) || $oursAt < \count($ours) || $theirsAt < \count($theirs)) {
                    $chunks[] = $this->chunk(\array_slice($base, $baseAt), \array_slice($ours, $oursAt), \array_slice($theirs, $theirsAt));
                }

                return $chunks;
            }

            $chunks[] = $this->chunk(\array_slice($base, $baseAt, $position - $baseAt), \array_slice($ours, $oursAt, $inOurs[$position] - $oursAt), \array_slice($theirs, $theirsAt, $inTheirs[$position] - $theirsAt));
            $baseAt = $position;
            $oursAt = $inOurs[$position];
            $theirsAt = $inTheirs[$position];
        }
    }

    /**
     * @param list<string> $base
     * @param list<string> $ours
     * @param list<string> $theirs
     */
    private function chunk(array $base, array $ours, array $theirs): MergeChunk
    {
        $kind = match (true) {
            $ours === $theirs => $ours === $base ? MergeChunkKind::Unchanged : MergeChunkKind::Both,
            $ours === $base => MergeChunkKind::Theirs,
            $theirs === $base => MergeChunkKind::Ours,
            default => MergeChunkKind::Conflict,
        };

        return new MergeChunk($kind, implode('', $base), implode('', $ours), implode('', $theirs));
    }
}
