<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Application\Linking;

use Phil\WikiBundle\Application\Linking\TitleMatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TitleMatcher::class)]
final class TitleMatcherTest extends TestCase
{
    public function testWholeWordsWhateverTheCaseEachOnce(): void
    {
        $matcher = new TitleMatcher(['algebra' => 'Algebra', 'linear-algebra' => 'Linear algebra', 'r-d' => 'R&D']);
        $done = [];

        self::assertSame(
            [[4, 'linear Algebra', 'linear-algebra'], [25, 'ALGEBRA', 'algebra'], [56, 'R&amp;D', 'r-d']],
            $matcher->find('See linear Algebra, then ALGEBRA, algebras, algebra and R&amp;D.', $done),
        );
        self::assertSame(['linear-algebra' => true, 'algebra' => true, 'r-d' => true], $done);
        self::assertSame([], $matcher->find('algebra again', $done));
        self::assertFalse($matcher->isEmpty());
    }

    public function testOutsideLinksCodeAndWikiLinks(): void
    {
        $matcher = new TitleMatcher(['algebra' => 'Algebra']);

        self::assertSame([], $matcher->find('<a href="/algebra">Algebra</a> <code>Algebra</code> [[Algebra]] <span data-x="Algebra">x</span>'));
        self::assertSame([[9, 'Algebra', 'algebra']], $matcher->find('[[x]] <b>Algebra</b>'));
    }

    public function testWordsOfOtherScripts(): void
    {
        $matcher = new TitleMatcher(['economie' => 'Économie', '2026' => 'Année 2026']);

        self::assertSame([[4, 'économie', 'economie']], $matcher->find('Une économie, économies'));
        self::assertSame([[0, 'année 2026', '2026']], $matcher->find('année 2026'));
        self::assertSame([], $matcher->find('xéconomie'));
        self::assertSame([], $matcher->find('économie_x'));
        self::assertSame([], $matcher->find('économie1'));
    }

    public function testTheBounds(): void
    {
        self::assertTrue(new TitleMatcher([])->isEmpty());
        self::assertSame([], new TitleMatcher([])->find('anything'));
        self::assertSame([], new TitleMatcher(['a' => 'A'])->find("\xff A"));
        self::assertSame([], new TitleMatcher(['a' => 'A'])->find(str_repeat(' ', 1_048_576).'A'));
        self::assertCount(1, new TitleMatcher(['a' => 'A'])->find(str_repeat(' ', 1_048_574).'A'));

        $titles = [];

        for ($i = 0; $i < 2_001; ++$i) {
            $titles['t'.$i] = 'Title'.$i;
        }

        $matcher = new TitleMatcher($titles);
        self::assertCount(1, $matcher->find('Title1999'));
        self::assertSame([], $matcher->find('Title2000'));
        self::assertCount(1, $matcher->find('Title150'));
    }

    public function testTheLongestTitleWinsAtAPosition(): void
    {
        $matcher = new TitleMatcher(['a' => 'New', 'b' => 'New York', 'c' => 'York']);

        self::assertSame([[0, 'New York', 'b'], [13, 'York', 'c']], $matcher->find('New York and York'));
        self::assertSame([[0, 'New', 'a'], [8, 'York', 'c']], new TitleMatcher(['a' => 'New', 'c' => 'York'])->find('New and York'));
    }

    public function testTwoTitlesOfOneSpellingKeepTheFirstSlug(): void
    {
        self::assertSame([[0, 'Same', 'one']], new TitleMatcher(['one' => 'Same', 'two' => 'SAME'])->find('Same'));
    }
}
