<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Application\Linking;

use Iterator;
use Phil\WikiBundle\Application\Linking\TitleMatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The edges of the matching: escaping, case, the order of the alternations, the chunks of a hundred titles and the
 * longest text read.
 */
#[CoversClass(TitleMatcher::class)]
final class TitleMatcherEdgesTest extends TestCase
{
    /**
     * @param array<int|string, string> $titles
     *
     * @return list<array{int, string, string}>
     */
    private function find(array $titles, string $html): array
    {
        return new TitleMatcher($titles)->find($html);
    }

    /**
     * @return Iterator<string, array{array<string, string>}>
     */
    public static function orders(): Iterator
    {
        yield 'the longest first' => [['data-science' => 'Data science', 'data' => 'Data']];
        yield 'the shortest first' => [['data' => 'Data', 'data-science' => 'Data science']];
    }

    /**
     * @param array<string, string> $titles
     */
    #[DataProvider('orders')]
    public function testTheLongestTitleWinsWhateverTheOrderGiven(array $titles): void
    {
        self::assertSame(
            [[0, 'Data science', 'data-science'], [17, 'Data', 'data']],
            $this->find($titles, 'Data science and Data'),
        );
    }

    public function testTheQuotesOfTheHtmlAreTheOnesOfTheTitle(): void
    {
        self::assertSame([[4, 'Tom&apos;s &quot;Q&quot;', 'toms-q']], $this->find(['toms-q' => 'Tom\'s "Q"'], 'See Tom&apos;s &quot;Q&quot; now'));
    }

    public function testATitleIsLookedForAsItIsWritten(): void
    {
        $hits = $this->find(['c' => 'C++', 'what' => 'What?', 'ac-dc' => 'AC/DC'], 'I like C++, What? and AC/DC.');

        self::assertSame(['c', 'what', 'ac-dc'], array_map(static fn (array $hit): string => $hit[2], $hits));
    }

    public function testTheCaseOfAnyScriptIsIgnored(): void
    {
        self::assertSame([[0, 'ÉCONOMIE', 'economie']], $this->find(['economie' => 'Économie'], 'ÉCONOMIE'));
    }

    public function testATextOfTheLongestLengthIsRead(): void
    {
        $html = 'Alpha '.str_repeat('x', TitleMatcher::MAX_LENGTH - 6);

        self::assertSame(TitleMatcher::MAX_LENGTH, \strlen($html));
        self::assertSame([[0, 'Alpha', 'alpha']], $this->find(['alpha' => 'Alpha'], $html));
        self::assertSame([], $this->find(['alpha' => 'Alpha'], $html.'x'));
    }

    /**
     * Titles of a hundred of the longest in a first alternation, the others in the next ones.
     *
     * @param array<string, string> $others
     *
     * @return array<string, string>
     */
    private function chunked(int $fillers, array $others): array
    {
        $titles = [];

        for ($i = 0; $i < $fillers; ++$i) {
            $titles[\sprintf('filler-%04d', $i)] = \sprintf('Filler padding title %04d', $i);
        }

        return $titles + $others;
    }

    public function testTheTitlesOfSeveralAlternationsComeInTheOrderOfTheText(): void
    {
        $titles = $this->chunked(98, ['alpha' => 'Alpha one two three', 'gamma' => 'Gamma one two three', 'beta' => 'Beta']);

        self::assertSame(
            [[0, 'Alpha one two three', 'alpha'], [21, 'Beta', 'beta'], [27, 'Gamma one two three', 'gamma']],
            $this->find($titles, 'Alpha one two three, Beta, Gamma one two three'),
        );
    }

    public function testTheTitlesOfSeveralAlternationsNeverOverlap(): void
    {
        $titles = $this->chunked(99, ['science-fiction' => 'science fiction', 'data-science' => 'Data science']);

        self::assertSame([[0, 'Data science', 'data-science']], $this->find($titles, 'Data science fiction'));
    }
}
