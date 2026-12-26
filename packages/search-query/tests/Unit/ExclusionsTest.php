<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversNamespace('Phil\SearchQuery')]
final class ExclusionsTest extends TestCase
{
    /**
     * @param list<string> $clauses
     */
    #[DataProvider('typedExclusions')]
    public function testNothingThatTouchesAnExclusionIsAskedFor(string $typed, array $clauses): void
    {
        self::assertSame($clauses, new SearchBox(labels: true)->clauses($typed));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function typedExclusions(): iterable
    {
        yield 'a phrase after an unknown name' => ['-inconnu:"jeu solo" dé', ['-"inconnu:"', '-"jeu solo"', 'dé']];
        yield 'a phrase after a word' => ['-un"deux trois" dé', ['-un', '-"deux trois"', 'dé']];
        yield 'a word after a phrase' => ['-"jeu solo"dé carte', ['-"jeu solo"', '-dé', 'carte']];
        yield 'a word after nothing between marks' => ['-""dé carte', ['-dé', 'carte']];
        yield 'a word after a value' => ['-tag:"a"b carte', ['-tag:a', '-b', 'carte']];
        yield 'a word after a label' => ['-[a]b carte', ['-[a]', '-b', 'carte']];
        yield 'a word after a closing mark' => ['-un”»deux carte', ['-un', '-deux', 'carte']];
        yield 'a closing mark before a space' => ['-un” deux', ['-un', 'deux']];
        yield 'a second hyphen' => ['-"a"-b c', ['-"a"', '-b', 'c']];
        yield 'nothing asked for turns into an exclusion' => ['"a"b', ['"a"', 'b']];
        yield 'a filter after a phrase' => ['-"a"tag:b c', ['-"a"', '-tag:b', 'c']];
    }
}
