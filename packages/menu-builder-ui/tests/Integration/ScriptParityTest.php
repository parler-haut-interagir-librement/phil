<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Integration;

use Phil\MenuBuilderUi\Domain\Enum\Move;
use Phil\MenuBuilderUi\Domain\ValueObject\MenuOutline;
use Phil\MenuBuilderUi\Tests\Unit\Outlines;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * The script and the server move the entries by the same rules: every outline of up to six entries, each entry, each
 * move, each number of levels.
 */
#[CoversClass(MenuOutline::class)]
final class ScriptParityTest extends TestCase
{
    public function testTheScriptMovesAsTheServerDoes(): void
    {
        $node = new ExecutableFinder()->find('node');

        if (null === $node) {
            self::markTestSkipped('This test needs Node.js.');
        }

        $outlines = iterator_to_array(Outlines::all(6), false);
        $process = new Process([$node, __DIR__.'/moves.mjs'], input: json_encode($outlines, \JSON_THROW_ON_ERROR));
        $process->mustRun();

        $results = json_decode($process->getOutput(), true, 16, \JSON_THROW_ON_ERROR);
        self::assertIsArray($results);
        self::assertCount(\count($outlines), $results);

        foreach ($outlines as $index => $written) {
            self::assertSame($this->expected(Outlines::of($written)), $results[$index], $written);
        }
    }

    /**
     * @return list<array{moves: list<list<string|null>>, without: string, place: list<int|string|null>}>
     */
    private function expected(MenuOutline $outline): array
    {
        $expected = [];

        foreach ($outline->entries as $entry) {
            $moves = [];

            foreach (range(1, 5) as $levels) {
                $moves[] = array_map(static function (Move $move) use ($outline, $entry, $levels): ?string {
                    $moved = $outline->move($entry->key, $move, $levels);

                    return $moved === $outline ? null : Outlines::written($moved);
                }, Move::cases());
            }

            $place = $outline->place($entry->key);
            $expected[] = [
                'moves' => $moves,
                'without' => 1 === \count($outline->entries) ? '' : Outlines::written($outline->without($entry->key)),
                'place' => [$place?->position, $place?->count, $place?->level, $place?->parent?->key],
            ];
        }

        return $expected;
    }
}
