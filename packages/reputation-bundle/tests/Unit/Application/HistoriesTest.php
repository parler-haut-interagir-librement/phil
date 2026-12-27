<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Tests\Unit\Application;

use InvalidArgumentException;
use Phil\Reputation\EntryType;
use Phil\ReputationBundle\Application\Histories;
use Phil\ReputationBundle\Application\HistoryEntry;
use Phil\ReputationBundle\Application\NoSerialVotes;
use Phil\ReputationBundle\Application\NoSubjects;
use Phil\ReputationBundle\Application\SubjectView;
use Phil\ReputationBundle\Tests\Unit\Fixture\Subjects;
use Phil\ReputationBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Histories::class)]
#[CoversClass(HistoryEntry::class)]
#[CoversClass(SubjectView::class)]
#[CoversClass(NoSubjects::class)]
#[CoversClass(NoSerialVotes::class)]
final class HistoriesTest extends TestCase
{
    /**
     * A subject made of digits is an integer key in PHP.
     */
    public function testAContributionTheReaderMayNoLongerSeeIsHidden(): void
    {
        $world = new World();
        $subjects = new Subjects([42 => 'My answer', 'answer:2' => 'Now private']);
        $histories = new Histories($world->reputation, $subjects);
        $world->recognitions->recognize('helpful', 'bob', 'ada', '42');
        $world->recognitions->recognize('helpful', 'cleo', 'ada', '42');
        $world->recognitions->recognize('accepted', 'bob', 'ada', 'answer:2');
        $world->recognitions->correct('ada', -5, 'mod', 'Merged');

        $titles = static fn (): array => array_map(static fn (HistoryEntry $entry): array => [$entry->subject?->title, $entry->hidden], $histories->of('ada', 'mod'));

        self::assertSame([[null, false], ['Now private', false], ['My answer', false], ['My answer', false]], $titles());
        self::assertSame([['mod', ['answer:2', '42']]], $subjects->asked);

        // Closed a moment later: the next reading hides it.
        $subjects->closed = ['answer:2'];
        self::assertSame([[null, false], [null, true], ['My answer', false], ['My answer', false]], $titles());
    }

    public function testALineSaysWhatItCounted(): void
    {
        $world = new World();
        $world->recognitions->recognize('accepted', 'bob', 'ada', 'answer:1');
        $world->recognitions->correct('ada', -5, 'mod', 'Merged');
        [$correction, $accepted] = new Histories($world->reputation, new NoSubjects())->of('ada', 'ada');

        self::assertEquals(new HistoryEntry(EntryType::Correction, -5, -5, $world->clock->now(), false, null, null, false, 'Merged'), $correction);
        self::assertEquals(new HistoryEntry(EntryType::Recognition, 15, 15, $world->clock->now(), false, 'accepted', null, true, null), $accepted);
        self::assertCount(1, new Histories($world->reputation, new NoSubjects())->of('ada', 'ada', 1));
    }

    public function testFiftyLinesByDefault(): void
    {
        $world = new World();

        for ($i = 0; $i < 51; ++$i) {
            $world->recognitions->recognize('helpful', 'peer-'.$i, 'ada', 'answer:1');
        }

        self::assertCount(50, new Histories($world->reputation, new NoSubjects())->of('ada', 'ada'));
    }

    public function testNothingIsAskedOfTheApplicationForAnEmptyHistory(): void
    {
        $world = new World();
        $subjects = new Subjects();
        $histories = new Histories($world->reputation, $subjects);
        self::assertSame([], $histories->of('ada', 'ada'));
        self::assertSame([], $histories->notHelpfulOf('ada'));
        $world->recognitions->correct('ada', 5, 'mod', 'Merged');
        $histories->of('ada', 'ada');

        self::assertSame([], $subjects->asked);
    }

    public function testTheSignalsAreSortedAndThoseHiddenAreLeftOut(): void
    {
        $world = new World();
        $histories = new Histories($world->reputation, new Subjects(['7' => 'Marked twice', 'answer:1' => 'Marked once', 'answer:3' => 'Closed'], ['answer:3']));

        foreach ([['bob', 'answer:3'], ['bob', 'answer:1'], ['bob', '7'], ['cleo', '7']] as [$by, $subject]) {
            $world->recognitions->markNotHelpful($by, 'ada', $subject);
        }

        self::assertEquals([
            ['subject' => new SubjectView('Marked twice', '/read/7'), 'count' => 2],
            ['subject' => new SubjectView('Marked once', '/read/answer:1'), 'count' => 1],
        ], $histories->notHelpfulOf('ada'));
        // Never in the history itself.
        self::assertSame([], $histories->of('ada', 'ada'));
    }

    public function testNothingIsShownUntilTheApplicationSaysSo(): void
    {
        self::assertSame([], new NoSubjects()->visibleTo('ada', ['answer:1']));
        self::assertSame([], new NoSerialVotes()->latest());
    }

    #[DataProvider('pages')]
    public function testThePageOfASubject(string $url): void
    {
        self::assertSame($url, new SubjectView('My answer', $url)->url);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pages(): iterable
    {
        yield 'the root' => ['/'];
        yield 'a path' => ['/answers/42?all=1#best'];
        yield 'accents' => ['/réponses/été'];
        yield 'https' => ['https://example.org/answers/42'];
        yield 'http, in capitals' => ['HTTP://example.org'];
    }

    #[DataProvider('refused')]
    public function testASubjectRefused(string $title, ?string $url): void
    {
        $this->expectException(InvalidArgumentException::class);
        new SubjectView($title, $url);
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function refused(): iterable
    {
        yield 'no title' => ['', null];
        yield 'spaces for a title' => [" \n", null];
        yield 'another host' => ['My answer', '//example.org'];
        yield 'another host, as a browser reads it' => ['My answer', '/\\example.org'];
        yield 'a script' => ['My answer', 'javascript:alert(1)'];
        yield 'a script after a line break' => ['My answer', "java\nscript:alert(1)"];
        yield 'a line break inside' => ['My answer', "/answers\n/42"];
        yield 'a line break at the end' => ['My answer', "/answers/42\n"];
        yield 'a relative path' => ['My answer', 'answers/42'];
        yield 'no host' => ['My answer', 'https:///answers'];
        yield 'nothing' => ['My answer', ''];
        yield 'a prefix before it' => ['My answer', ' https://example.org'];
        yield 'not UTF-8' => ['My answer', "/\xFF"];
    }
}
