<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Tests\Unit\Revision;

use DateTimeImmutable;
use Phil\ContentArchive\ChangeKind;
use Phil\ContentArchive\EditorialChanges;
use Phil\ContentArchive\Exception\InvalidConfiguration;
use Phil\ContentArchive\FieldChange;
use Phil\ContentArchive\Revision\Review;
use Phil\ContentArchive\Revision\Revision;
use Phil\ContentArchive\Revision\RevisionGroup;
use Phil\ContentArchive\Revision\RevisionHistory;
use Phil\ContentArchive\Revision\RevisionMatch;
use Phil\ContentArchive\Revision\RevisionRef;
use Phil\ContentArchive\Revision\Revisions;
use Phil\ContentArchive\Tests\Unit\Fixture\Samples;
use Phil\ContentTransfer\ItemRef;
use Phil\ShareLinks\SharedResource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Revisions::class)]
#[CoversClass(Revision::class)]
#[CoversClass(RevisionHistory::class)]
#[CoversClass(RevisionGroup::class)]
#[CoversClass(RevisionMatch::class)]
#[CoversClass(RevisionRef::class)]
#[CoversClass(Review::class)]
final class RevisionsTest extends TestCase
{
    /**
     * @param list<string>                           $titles
     * @param list<array{list<string>, string|null}> $expected the revisions of each group, and the one it returns to
     */
    #[DataProvider('histories')]
    public function testIdenticalSavesAreOneGroup(array $titles, array $expected): void
    {
        $groups = new Revisions(Samples::models())->groups($this->history($titles));

        self::assertSame($expected, array_map(static fn (RevisionGroup $group): array => [array_map(static fn (Revision $revision): string => $revision->id, $group->revisions), $group->returnsTo?->id], $groups));
    }

    /**
     * @return iterable<string, array{list<string>, list<array{list<string>, string|null}>}>
     */
    public static function histories(): iterable
    {
        yield 'one' => [['A'], [[['r0'], null]]];
        yield 'A, A, B' => [['A', 'A', 'B'], [[['r0', 'r1'], null], [['r2'], null]]];
        yield 'A, B, A' => [['A', 'B', 'A'], [[['r0'], null], [['r1'], null], [['r2'], 'r0']]];
        yield 'A, A, B, A, B, B' => [['A', 'A', 'B', 'A', 'B', 'B'], [[['r0', 'r1'], null], [['r2'], null], [['r3'], 'r1'], [['r4', 'r5'], 'r2']]];
    }

    public function testACounterMakesNoGroup(): void
    {
        $history = new RevisionHistory(Samples::ref('page:42'), [$this->revision('a', ['views' => 1]), $this->revision('b', ['views' => 2])], 'b');
        $groups = new Revisions(Samples::models())->groups($history);

        self::assertCount(1, $groups);
        self::assertSame('a', $groups[0]->first()->id);
        self::assertSame('b', $groups[0]->last()->id);
    }

    public function testOnlySomeRevisions(): void
    {
        $history = $this->history(['A', 'B', 'A']);

        self::assertCount(1, new Revisions(Samples::models())->groups($history, [$history->revisions[0], $history->revisions[2]]));
        self::assertSame([], new Revisions(Samples::models())->groups($history, []));
    }

    public function testAnOlderTextThatIsCurrentAgain(): void
    {
        $body = Samples::document('un');
        $history = new RevisionHistory(Samples::ref('page:42'), [
            $this->revision('a', ['title' => 'T', 'body' => $body, 'image' => 'x', 'views' => 1]),
            $this->revision('b', ['title' => 'T', 'body' => Samples::document('deux')]),
            $this->revision('c', ['title' => 'U', 'body' => $body]),
            $this->revision('d', ['title' => 'T', 'body' => $body, 'image' => 'y', 'views' => 2]),
            $this->revision('e', ['title' => 'T', 'body' => $body, 'image' => 'y']),
        ], 'd');
        $revisions = new Revisions(Samples::models());

        $matches = $revisions->matchingCurrent($history);

        self::assertSame(['a', 'e'], array_map(static fn (RevisionMatch $match): string => $match->revision->id, $matches));
        self::assertSame(['title', 'body'], $matches[0]->covered);
        self::assertEquals([new FieldChange('image', ChangeKind::Changed, 'x', 'y')], $matches[0]->elsewhere);
        self::assertSame([], $matches[1]->elsewhere);

        $matches = $revisions->matchingCurrent($history, ['body']);

        self::assertSame(['a', 'c', 'e'], array_map(static fn (RevisionMatch $match): string => $match->revision->id, $matches));
        self::assertSame(['title', 'image'], array_map(static fn (FieldChange $change): string => $change->field, $matches[1]->elsewhere));
    }

    public function testAKindWithoutBodyIsComparedByItsTitle(): void
    {
        $history = new RevisionHistory(Samples::ref('author:ana'), [$this->revision('a', ['name' => 'Ana', 'bio' => 'x']), $this->revision('b', ['name' => 'Ana'])], 'b');

        self::assertSame(['name'], new Revisions(Samples::models())->matchingCurrent($history)[0]->covered);
    }

    public function testAReviewStaysOnItsRevision(): void
    {
        $history = new RevisionHistory(Samples::ref('page:42'), [
            $this->revision('a', ['title' => 'A']),
            $this->revision('b', ['title' => 'B']),
            new Revision('auto', new DateTimeImmutable('2026-12-23'), ['title' => 'brouillon'], autosave: true),
            $this->revision('c', ['title' => 'C']),
            new Revision('auto2', new DateTimeImmutable('2026-12-23'), ['title' => 'brouillon'], autosave: true),
        ], 'c');
        $revisions = new Revisions(Samples::models());

        $review = $revisions->review($history, new RevisionRef(Samples::ref('page:42'), 'a'));

        self::assertSame('a', $review?->revision->id);
        self::assertFalse($review->isCurrent);
        self::assertSame(['b', 'c'], array_map(static fn (Revision $revision): string => $revision->id, $review->newer));
        self::assertEquals([new FieldChange('title', ChangeKind::Changed, 'A', 'C')], $review->changes);
        self::assertTrue($review->isOutdated());

        $current = $revisions->review($history, new RevisionRef(Samples::ref('page:42'), 'c'));

        self::assertTrue($current?->isCurrent);
        self::assertSame([], $current->newer);
        self::assertFalse($current->isOutdated());
        self::assertNull($revisions->review($history, new RevisionRef(Samples::ref('page:42'), 'purgee')));
        self::assertNull($revisions->review($history, new RevisionRef(Samples::ref('page:43'), 'a')));
    }

    public function testAHistoryHoldsItsCurrentRevisionAndEachOnce(): void
    {
        $history = $this->history(['A', 'B', 'C']);

        self::assertSame($history->revisions[2], $history->current);
        self::assertSame([$history->revisions[1], $history->revisions[2]], $history->after($history->revisions[0]));
        self::assertSame([], $history->after($this->revision('ailleurs')));

        foreach (['Two revisions of a history have the same identifier.' => [[$this->revision('a'), $this->revision('a')], 'a'], 'The current revision is one of the history.' => [[$this->revision('a')], 'b']] as $message => [$revisions, $current]) {
            try {
                new RevisionHistory(Samples::ref('page:42'), $revisions, $current);
                self::fail('The history is taken.');
            } catch (InvalidConfiguration $invalidConfiguration) {
                self::assertSame($message, $invalidConfiguration->getMessage());
            }
        }
    }

    #[DataProvider('resources')]
    public function testARevisionReadsBackFromItsResource(string $id, string $revision, string $resource): void
    {
        $ref = new RevisionRef(new ItemRef('page', $id), $revision);

        self::assertSame($resource, $ref->resourceId());
        self::assertEquals($ref, RevisionRef::fromResourceId($resource));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function resources(): iterable
    {
        yield 'a page' => ['42', 'r7', 'page:42@r7'];
        yield 'an identifier with signs' => ['a:b@c', '7.a_b-c', 'page:a:b@c@7.a_b-c'];
        yield 'the longest' => [str_repeat('x', 185), str_repeat('9', 64), 'page:'.str_repeat('x', 185).'@'.str_repeat('9', 64)];
        yield 'a longest one counted in characters' => [str_repeat('é', 95), str_repeat('9', 64), 'page:'.str_repeat('é', 95).'@'.str_repeat('9', 64)];
    }

    #[DataProvider('wrongResources')]
    public function testAResourceThatNamesNoRevision(string $resource, string $message): void
    {
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessageIsOrContains($message);

        RevisionRef::fromResourceId($resource);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function wrongResources(): iterable
    {
        $revision = 'The identifier of a revision is 1 to 64 letters, digits, ".", "_" or "-".';

        yield 'no revision' => ['page:42', 'The identifier of the resource names no revision.'];
        yield 'an empty revision' => ['page:42@', $revision];
        yield 'a long revision' => ['page:42@'.str_repeat('x', 65), $revision];
        yield 'a line after' => ["page:42@r7\n", $revision];
        yield 'a null character' => ["page:42@r\u{0}7", $revision];
        yield 'a null character in the content' => ["page:4\u{0}2@r7", 'The identifier of an item is'];
        yield 'no content' => ['42@r7', 'The key of an item is'];
        yield 'too long together' => ['page:'.str_repeat('x', 186).'@'.str_repeat('9', 64), 'The identifiers of the content and of its revision hold 255 characters at most together.'];
    }

    public function testTheIdentifierOfARevision(): void
    {
        self::assertSame(str_repeat('x', 64), $this->revision(str_repeat('x', 64))->id);
        $this->expectExceptionObject(InvalidConfiguration::because('The identifier of a revision is 1 to 64 letters, digits, ".", "_" or "-".'));

        $this->revision("r1\n");
    }

    public function testARevisionIsADraftUnlessItSaysOtherwise(): void
    {
        $revision = $this->revision('r1');

        self::assertSame([false, false, ''], [$revision->autosave, $revision->published, $revision->label ?? '']);
        $this->expectException(InvalidConfiguration::class);

        $this->revision('é1');
    }

    public function testTheChangesOfAnApplication(): void
    {
        $history = new RevisionHistory(Samples::ref('page:42'), [$this->revision('a', ['views' => 1]), $this->revision('b', ['views' => 2])], 'b');

        self::assertCount(2, new Revisions(Samples::models(), new EditorialChanges())->groups($history));
    }

    /**
     * The example of doc/revisions.md, with phil/share-links.
     */
    public function testARevisionIsAResourceToShare(): void
    {
        $ref = new RevisionRef(Samples::ref('page:42'), 'r5');
        $resource = new SharedResource(RevisionRef::RESOURCE_TYPE, $ref->resourceId());

        self::assertEquals($ref, RevisionRef::fromResourceId($resource->id));
    }

    /**
     * @param list<string> $titles
     */
    private function history(array $titles): RevisionHistory
    {
        $revisions = [];

        foreach ($titles as $position => $title) {
            $revisions[] = $this->revision('r'.$position, ['title' => $title, 'body' => Samples::document($title)]);
        }

        return new RevisionHistory(Samples::ref('page:42'), $revisions, 'r'.(\count($titles) - 1));
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function revision(string $id, array $fields = []): Revision
    {
        return new Revision($id, new DateTimeImmutable('2026-12-23'), $fields);
    }
}
