<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Tests\Unit\Domain;

use Phil\TimelineBundle\Domain\Exception\InvalidTimeline;
use Phil\TimelineBundle\Domain\Exception\TimelineNotFound;
use Phil\TimelineBundle\Domain\FuzzyDate;
use Phil\TimelineBundle\Domain\Rules;
use Phil\TimelineBundle\Domain\ValueObject\Entry;
use Phil\TimelineBundle\Domain\ValueObject\Era;
use Phil\TimelineBundle\Domain\ValueObject\Place;
use Phil\TimelineBundle\Domain\ValueObject\Thread;
use Phil\TimelineBundle\Domain\ValueObject\Timeline;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Rules::class)]
#[CoversClass(Thread::class)]
#[CoversClass(Place::class)]
#[CoversClass(Era::class)]
#[CoversClass(Entry::class)]
#[CoversClass(Timeline::class)]
#[CoversClass(InvalidTimeline::class)]
#[CoversClass(TimelineNotFound::class)]
final class ModelTest extends TestCase
{
    public function testIdentifiersKeepTheirRule(): void
    {
        self::assertSame('a', Rules::id('a', 'x'));
        self::assertSame('7.b_c:d-e', Rules::id('7.b_c:d-e', 'x'));
        self::assertSame(str_repeat('a', 64), Rules::id(str_repeat('a', 64), 'x'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function wrongIdentifiers(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('a', 65)];
        yield 'a dash first' => ['-a'];
        yield 'a space' => ['a b'];
        yield 'a slash' => ['a/b'];
        yield 'a newline after' => ["a\n"];
        yield 'an accent' => ['é'];
    }

    #[DataProvider('wrongIdentifiers')]
    public function testAWrongIdentifierIsRefused(string $id): void
    {
        $this->expectException(InvalidTimeline::class);
        $this->expectExceptionMessageIsOrContains('The identifier of a thing is a letter or a digit');

        Rules::id($id, 'a thing');
    }

    public function testTextsAreTrimmedAndBounded(): void
    {
        self::assertSame('Ada', Rules::text("  Ada\n", 3, 'x'));
        self::assertSame('ééé', Rules::text('ééé', 3, 'x'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function wrongTexts(): iterable
    {
        yield 'blank' => ['   '];
        yield 'too long' => ['éééé'];
        yield 'not UTF-8' => ["\xC3"];
    }

    #[DataProvider('wrongTexts')]
    public function testAWrongTextIsRefused(string $text): void
    {
        $this->expectException(InvalidTimeline::class);
        $this->expectExceptionMessageIsOrContains('The title of a thing is a text of 1 to 3 characters, in UTF-8.');

        Rules::text($text, 3, 'the title of a thing');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function addresses(): iterable
    {
        yield 'a path' => ['/talks/2024'];
        yield 'the root' => ['/'];
        yield 'http' => ['http://example.com/a'];
        yield 'https' => ['https://example.com/a?b=c#d'];
        yield 'the longest' => ['/'.str_repeat('a', 2047)];
    }

    #[DataProvider('addresses')]
    public function testAnAddressOfThePageIsKept(string $url): void
    {
        self::assertSame($url, Rules::url($url));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function wrongAddresses(): iterable
    {
        yield 'empty' => [''];
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'data' => ['data:text/html,x'];
        yield 'another host by //' => ['//evil.example'];
        yield 'a backslash' => ['/\\evil.example'];
        yield 'a backslash in an address' => ['https://example.com\\a'];
        yield 'a space' => ['/a b'];
        yield 'a tab' => ["/a\tb"];
        yield 'a delete' => ["/a\x7Fb"];
        yield 'a relative path' => ['talks/2024'];
        yield 'not an address' => ['http://'];
        yield 'too long' => ['/'.str_repeat('a', 2048)];
        yield 'ftp' => ['ftp://example.com/a'];
    }

    #[DataProvider('wrongAddresses')]
    public function testAnAddressThatCouldHarmIsRefused(string $url): void
    {
        $this->expectException(InvalidTimeline::class);
        $this->expectExceptionMessageIsOrContains('An address is a path of the site');

        Rules::url($url);
    }

    public function testAThreadKeepsItsLabel(): void
    {
        $thread = new Thread('talks', ' Talks ');

        self::assertSame(['talks', 'Talks'], [$thread->id, $thread->label]);
    }

    public function testAThreadNeedsALabel(): void
    {
        $this->expectExceptionMessageIsOrContains('The label of a thread');

        new Thread('talks', '');
    }

    public function testAPlaceKeepsItsCoordinates(): void
    {
        $place = new Place('quebec', ' Québec ', 46.81, -71.21);

        self::assertSame(['quebec', 'Québec', 46.81, -71.21], [$place->id, $place->label, $place->latitude, $place->longitude]);
        self::assertTrue($place->isMapped());
        self::assertFalse(new Place('nowhere', 'Nowhere')->isMapped());
        self::assertTrue(new Place('pole', 'Pole', -90.0, 180.0)->isMapped());
        self::assertTrue(new Place('other', 'Other', 90.0, -180.0)->isMapped());
    }

    public function testAPlaceNeedsALabel(): void
    {
        $this->expectExceptionMessageIsOrContains('The label of a place');

        new Place('quebec', ' ');
    }

    /**
     * @return iterable<string, array{?float, ?float, string}>
     */
    public static function wrongCoordinates(): iterable
    {
        yield 'a latitude alone' => [46.8, null, 'both its latitude and its longitude'];
        yield 'a longitude alone' => [null, -71.2, 'both its latitude and its longitude'];
        yield 'north of the pole' => [90.1, 0.0, 'A latitude runs from -90 to 90'];
        yield 'south of the pole' => [-90.1, 0.0, 'A latitude runs from -90 to 90'];
        yield 'east of the line' => [0.0, 180.1, 'A latitude runs from -90 to 90'];
        yield 'west of the line' => [0.0, -180.1, 'A latitude runs from -90 to 90'];
        yield 'not a number' => [\NAN, 0.0, 'A latitude runs from -90 to 90'];
        yield 'an infinite longitude' => [0.0, \INF, 'A latitude runs from -90 to 90'];
    }

    #[DataProvider('wrongCoordinates')]
    public function testWrongCoordinatesAreRefused(?float $latitude, ?float $longitude, string $message): void
    {
        $this->expectException(InvalidTimeline::class);
        $this->expectExceptionMessageIsOrContains($message);

        new Place('p', 'P', $latitude, $longitude);
    }

    public function testAnEraHoldsTheEntriesThatStartInIt(): void
    {
        $era = new Era('studies', ' Studies ', FuzzyDate::parse('1994'), FuzzyDate::parse('1999'));

        self::assertSame(['studies', 'Studies', null], [$era->id, $era->title, $era->thread]);
        self::assertTrue($era->holds($this->entry('1994-01-01T00:00')));
        self::assertTrue($era->holds($this->entry('1999-12-31T23:59')));
        self::assertTrue($era->holds($this->entry('..1994')));
        self::assertFalse($era->holds($this->entry('1993-12-31T23:59')));
        self::assertFalse($era->holds($this->entry('2000-01-01T00:00')));
        self::assertFalse($era->holds($this->entry('1999..')));
    }

    public function testAnEraWithoutAnEndLasts(): void
    {
        $era = new Era('now', 'Now', FuzzyDate::parse('2020'));

        self::assertTrue($era->holds($this->entry('9999')));
        self::assertFalse($era->holds($this->entry('2019')));
    }

    public function testAnEraOfAThreadHoldsOnlyItsEntries(): void
    {
        $era = new Era('talks', 'Talks', FuzzyDate::parse('2020'), null, 'talks');

        self::assertSame('talks', $era->thread);
        self::assertTrue($era->holds($this->entry('2021', 'talks')));
        self::assertFalse($era->holds($this->entry('2021', 'work')));
        self::assertFalse($era->holds($this->entry('2021')));
        self::assertTrue(new Era('all', 'All', FuzzyDate::parse('2020'))->holds($this->entry('2021', 'work')));
    }

    public function testAnEraEndsOnOrAfterItsStart(): void
    {
        self::assertSame('2020', new Era('a', 'A', FuzzyDate::parse('2020-06'), FuzzyDate::parse('2020'))->end?->toString());

        $this->expectException(InvalidTimeline::class);
        $this->expectExceptionMessageIsOrContains('The era "a" ends before it starts.');

        new Era('a', 'A', FuzzyDate::parse('2020'), FuzzyDate::parse('2019'));
    }

    public function testAnEraKeepsTheRuleOfItsThread(): void
    {
        $this->expectExceptionMessageIsOrContains('The identifier of the thread of an era');

        new Era('a', 'A', FuzzyDate::parse('2020'), null, 'a thread');
    }

    public function testAnEntryKeepsWhatItIsGiven(): void
    {
        $place = new Place('quebec', 'Québec');
        $entry = new Entry('e1', ' First talk ', FuzzyDate::parse('2024-05'), FuzzyDate::parse('2024-06'), 'talks', ' A summary ', '/talks/1', $place);

        self::assertSame(['e1', 'First talk', '2024-05', '2024-06', 'talks', 'A summary', '/talks/1'], [$entry->id, $entry->title, $entry->date->toString(), $entry->end?->toString(), $entry->thread, $entry->summary, $entry->url]);
        self::assertSame($place, $entry->place);
        self::assertNull($this->entry('2024')->summary);
        self::assertNull($this->entry('2024')->url);
    }

    public function testAnEntryMayEndAtTheMinuteItStarts(): void
    {
        self::assertNotNull(new Entry('e', 'E', FuzzyDate::parse('2024-05-31T10:00'), FuzzyDate::parse('2024-05-31T10:00'))->end);
        self::assertNotNull(new Era('e', 'E', FuzzyDate::parse('2024-05-31T10:00'), FuzzyDate::parse('2024-05-31T10:00'))->end);
    }

    public function testAnEntryEndsOnOrAfterItsStart(): void
    {
        self::assertNotNull(new Entry('e', 'E', FuzzyDate::parse('2024-05-31'), FuzzyDate::parse('2024-05'))->end);

        $this->expectException(InvalidTimeline::class);
        $this->expectExceptionMessageIsOrContains('The entry "e" ends before it starts.');

        new Entry('e', 'E', FuzzyDate::parse('2024-05'), FuzzyDate::parse('2024-04-30'));
    }

    public function testAnEntryKeepsTheRulesOfItsParts(): void
    {
        foreach ([
            static fn (): Entry => new Entry('e e', 'E', FuzzyDate::parse('2024')),
            static fn (): Entry => new Entry('e', '', FuzzyDate::parse('2024')),
            static fn (): Entry => new Entry('e', 'E', FuzzyDate::parse('2024'), thread: 'a thread'),
            static fn (): Entry => new Entry('e', 'E', FuzzyDate::parse('2024'), summary: str_repeat('a', 1001)),
            static fn (): Entry => new Entry('e', 'E', FuzzyDate::parse('2024'), url: 'javascript:x'),
        ] as $index => $make) {
            try {
                $make();
                self::fail(\sprintf('Case %d is refused.', $index));
            } catch (InvalidTimeline) {
                self::addToAssertionCount(1);
            }
        }

        self::assertSame(1000, mb_strlen((string) new Entry('e', 'E', FuzzyDate::parse('2024'), summary: str_repeat('é', 1000))->summary));
        self::assertSame(200, mb_strlen(new Entry('e', str_repeat('é', 200), FuzzyDate::parse('2024'))->title));
    }

    public function testATimelineSortsItsErasByStart(): void
    {
        $timeline = new Timeline('career', ' Career ', ['entered', 'talks'], [new Thread('work', 'Work'), new Thread('talks', 'Talks')], [
            new Era('b', 'B', FuzzyDate::parse('2010')),
            new Era('a', 'A', FuzzyDate::parse('2000'), null, 'work'),
        ], 20);

        self::assertSame('Career', $timeline->title);
        self::assertSame(['entered', 'talks'], $timeline->sources);
        self::assertSame(['a', 'b'], array_map(static fn (Era $era): string => $era->id, $timeline->eras));
        self::assertSame('Talks', $timeline->thread('talks')?->label);
        self::assertSame('Work', $timeline->thread('work')?->label);
        self::assertNull($timeline->thread('none'));
        self::assertSame(20, $timeline->maxEntries);
        self::assertSame(Timeline::DEFAULT_MAX_ENTRIES, new Timeline('a', 'A', ['entered'])->maxEntries);
        self::assertSame(10_000, new Timeline('a', 'A', ['entered'], maxEntries: 10_000)->maxEntries);
        self::assertSame(1, new Timeline('a', 'A', ['entered'], maxEntries: 1)->maxEntries);
        self::assertSame('a-b_7', new Timeline('a-b_7', 'A', ['a-b_7'])->name);
    }

    /**
     * @return iterable<string, array{callable(): Timeline, string}>
     */
    public static function wrongTimelines(): iterable
    {
        yield 'an uppercase name' => [static fn (): Timeline => new Timeline('Career', 'C', ['entered']), 'The name of a timeline is a lowercase letter'];
        yield 'a name after a newline' => [static fn (): Timeline => new Timeline("career\n", 'C', ['entered']), 'The name of a timeline is a lowercase letter'];
        yield 'a long name' => [static fn (): Timeline => new Timeline('a'.str_repeat('b', 64), 'C', ['entered']), 'The name of a timeline is a lowercase letter'];
        yield 'no title' => [static fn (): Timeline => new Timeline('c', ' ', ['entered']), 'The title of a timeline'];
        yield 'no source' => [static fn (): Timeline => new Timeline('c', 'C', []), 'The timeline "c" names at least one source, each once.'];
        yield 'a source twice' => [static fn (): Timeline => new Timeline('c', 'C', ['entered', 'entered']), 'The timeline "c" names at least one source, each once.'];
        yield 'a source that is not a name' => [static fn (): Timeline => new Timeline('c', 'C', ['entered', 'My Source']), 'The source "My Source" of the timeline "c" is not a name'];
        yield 'no entry shown' => [static fn (): Timeline => new Timeline('c', 'C', ['entered'], maxEntries: 0), 'A timeline shows from 1 to 10000 entries.'];
        yield 'too many entries shown' => [static fn (): Timeline => new Timeline('c', 'C', ['entered'], maxEntries: 10_001), 'A timeline shows from 1 to 10000 entries.'];
        yield 'a thread twice' => [static fn (): Timeline => new Timeline('c', 'C', ['entered'], [new Thread('a', 'A'), new Thread('a', 'B')]), 'The timeline "c" names each thread once.'];
        yield 'an era of an unknown thread' => [static fn (): Timeline => new Timeline('c', 'C', ['entered'], [new Thread('a', 'A')], [new Era('e', 'E', FuzzyDate::parse('2020'), null, 'b')]), 'The era "e" names the thread "b", which the timeline "c" does not have.'];
        yield 'an era twice' => [static fn (): Timeline => new Timeline('c', 'C', ['entered'], [], [new Era('e', 'E', FuzzyDate::parse('2020')), new Era('e', 'F', FuzzyDate::parse('2021'))]), 'The timeline "c" names each era once.'];
    }

    /**
     * @param callable(): Timeline $make
     */
    #[DataProvider('wrongTimelines')]
    public function testAWrongTimelineIsRefused(callable $make, string $message): void
    {
        $this->expectException(InvalidTimeline::class);
        $this->expectExceptionMessageIsOrContains($message);

        $make();
    }

    public function testATimelineNotFoundSaysItsName(): void
    {
        self::assertSame('No timeline is named "career".', TimelineNotFound::named('career')->getMessage());
    }

    private function entry(string $date, ?string $thread = null): Entry
    {
        return new Entry('e', 'E', FuzzyDate::parse($date), thread: $thread);
    }
}
