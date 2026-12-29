<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Unit\Application\Publication;

use ArrayObject;
use Phil\AuditBundle\Application\AuditTrail;
use Phil\ContentBundle\Application\Normalizer\ExcerptNormalizer;
use Phil\ContentBundle\Application\Pipeline\ContentNormalizer;
use Phil\ContentBundle\Application\Publication\ArchivedVersion;
use Phil\ContentBundle\Application\Publication\ContentArchive;
use Phil\ContentBundle\Application\Publication\VersionErased;
use Phil\ContentBundle\Application\Publication\VersionErasure;
use Phil\ContentBundle\Domain\Dimension\Stage;
use Phil\ContentBundle\Domain\Draft\WorkingCopy;
use Phil\ContentBundle\Domain\Exception\ContentNotFound;
use Phil\ContentBundle\Domain\Exception\InvalidContent;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentBundle\Infrastructure\Audit\AuditVersionErasures;
use Phil\ContentBundle\Tests\Unit\Fixture\AuditRows;
use Phil\ContentBundle\Tests\Unit\Fixture\InMemoryContents;
use Phil\ContentBundle\Tests\Unit\Fixture\InMemoryWorkingCopies;
use Phil\ContentBundle\Tests\Unit\Fixture\JsonFields;
use Phil\LocaleDimensions\Locale;
use Phil\LocaleDimensions\Version;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionParameter;
use Symfony\Component\Clock\MockClock;
use Throwable;

#[CoversClass(VersionErasure::class)]
#[CoversClass(VersionErased::class)]
#[CoversClass(ContentArchive::class)]
#[CoversClass(AuditVersionErasures::class)]
final class VersionErasureTest extends TestCase
{
    private const string SECRET = 'Call Ada at 514-555-0199';

    public function testTheErasedVersionIsReadNeitherInTheHistoryNorInAComparison(): void
    {
        [$contents, $reference] = $this->fourVersions();
        $archive = $this->archive($contents);
        $fr = Locale::fromString('fr');
        $root = $contents->roots->find($reference);
        self::assertNotNull($root);
        $rows = \count($contents->rows->findAll($root, Stage::Draft, Version::of(2)));
        self::assertGreaterThan(0, $rows);
        self::assertSame(['excerptTitle' => ['from' => 'Un', 'to' => self::SECRET]], $archive->compare($reference, $fr, 1, 2));

        /** @var list<VersionErased> $events */
        $events = [];
        $contents->dispatcher->addListener(VersionErased::class, static function (VersionErased $event) use (&$events, $contents, $root): void {
            self::assertSame([], $contents->rows->findAll($root, Stage::Draft, Version::of(2)), 'The rows are gone when the trail records the erasure.');
            $events[] = $event;
        });
        $runs = $contents->transaction->runs;

        self::assertSame($rows, $this->erasure($contents)->erase($reference, 2, 'mod', 'erasure-01'));

        self::assertSame($runs + 1, $contents->transaction->runs, 'One transaction.');
        self::assertEquals([new VersionErased('example:1', 2, $rows, 0, 'mod', 'erasure-01')], $events);
        self::assertSame([3, 1], array_map(static fn (ArchivedVersion $published): int => $published->version, $archive->history($reference, $fr)));
        self::assertNotContains(self::SECRET, array_map(static fn (ArchivedVersion $published): string => print_r($published, true), $archive->history($reference, $fr)));
        self::assertSame([], $contents->rows->findAll($root, Stage::Draft, Version::of(2)));
        self::assertSame('Trois', $archive->read($reference, $fr, 3)['excerptTitle'], 'The other versions keep their numbers.');
        self::assertSame(['excerptTitle' => ['from' => 'Un', 'to' => 'Trois']], $archive->compare($reference, $fr, 1, 3));

        foreach ([static fn (): array => $archive->read($reference, $fr, 2), static fn (): array => $archive->compare($reference, $fr, 1, 2), static fn (): array => $archive->compare($reference, $fr, 2, 3)] as $reading) {
            try {
                $reading();
                self::fail('The erased version was read.');
            } catch (ContentNotFound $contentNotFound) {
                self::assertStringNotContainsString('555', $contentNotFound->getMessage());
            }
        }

        self::assertSame(0, $this->erasure($contents)->erase($reference, 2, 'mod', 'other'), 'Erased already.');
        self::assertCount(1, $events, 'Announced once.');
        self::assertGreaterThan(0, new VersionErasure($contents->roots, $contents->rows, $contents->transaction)->erase($reference, 1, 'mod'), 'Without a dispatcher, the erasure runs all the same.');
        self::assertCount(1, $events);
        self::assertSame([3], array_map(static fn (ArchivedVersion $published): int => $published->version, $archive->history($reference, $fr)));
    }

    public function testTheWorkingCopiesGoWithTheVersionAndThoseKeptSinceWithTheNextErasure(): void
    {
        [$contents, $reference] = $this->fourVersions();
        $copies = new InMemoryWorkingCopies();
        $other = ContentReference::of('example', '2');
        $now = $contents->clock->now();
        $copies->add(WorkingCopy::autosave($reference, Locale::fromString('en'), 'ada', ['excerptTitle' => self::SECRET], $now));
        $copies->add(WorkingCopy::named($reference, Locale::fromString('fr'), 'longue', 'bob', ['excerptTitle' => self::SECRET], $now));
        $copies->add(WorkingCopy::named($other, Locale::fromString('fr'), 'longue', 'bob', [], $now));

        $erasure = new VersionErasure($contents->roots, $contents->rows, $contents->transaction, $contents->dispatcher, $copies);

        /** @var ArrayObject<int, array{int, int}> $erased */
        $erased = new ArrayObject();
        $contents->dispatcher->addListener(VersionErased::class, static function (VersionErased $event) use ($erased, $copies, $reference): void {
            self::assertSame([], $copies->findAllOf($reference));
            $erased[] = [$event->rows, $event->copies];
        });
        $locked = \count($contents->roots->locked);

        $rows = $erasure->erase($reference, 2, 'mod');
        self::assertSame([[$rows, 2]], $erased->getArrayCopy());
        self::assertCount($locked + 1, $contents->roots->locked);
        self::assertCount(1, $copies->findAllOf($other));

        $copies->add(WorkingCopy::autosave($reference, Locale::fromString('fr'), 'ada', ['excerptTitle' => self::SECRET], $now));
        self::assertSame(0, $erasure->erase($reference, 2, 'mod'));
        self::assertSame([[$rows, 2], [0, 1]], $erased->getArrayCopy(), 'A copy that was open during the erasure.');

        self::assertSame(0, $erasure->erase($reference, 2, 'mod'));
        self::assertCount(2, $erased);
    }

    public function testTheComparisonListsAddedAndRemovedFields(): void
    {
        $contents = new InMemoryContents();
        $reference = $contents->manager->create('example', 'fr', ['excerptTitle' => 'Un']);
        $contents->manager->publish($reference, 'fr');
        $contents->manager->edit($reference, 'fr', ['excerptTitle' => 'Un', 'excerptDescription' => 'Plus']);
        $contents->manager->publish($reference, 'fr');

        $archive = $this->archive($contents);
        $fr = Locale::fromString('fr');

        self::assertSame(['excerptDescription' => ['from' => null, 'to' => 'Plus']], $archive->compare($reference, $fr, 1, 2));
        self::assertSame(['excerptDescription' => ['from' => 'Plus', 'to' => null]], $archive->compare($reference, $fr, 2, 1));
        self::assertSame([], $archive->compare($reference, $fr, 2, 2));

        $contents->manager->edit($reference, 'fr', ['excerptTitle' => 'Trois', 'excerptDescription' => 'Moins']);
        $contents->manager->publish($reference, 'fr');
        self::assertSame([
            'excerptDescription' => ['from' => 'Plus', 'to' => 'Moins'],
            'excerptTitle' => ['from' => 'Un', 'to' => 'Trois'],
        ], $archive->compare($reference, $fr, 2, 3), 'Every changed field, by name.');
    }

    public function testWhatIsRefused(): void
    {
        [$contents, $reference] = $this->fourVersions();
        $erasure = $this->erasure($contents);

        $this->assertRefused(InvalidContent::class, 'The latest version is where the drafts are edited: revise the content first, then erase the older version.', static fn (): int => $erasure->erase($reference, 4, 'mod'));
        $this->assertRefused(InvalidContent::class, 'A locale is live from version 3: publish a later version first, then erase it.', static fn (): int => $erasure->erase($reference, 3, 'mod'));
        $this->assertRefused(ContentNotFound::class, '', static fn (): int => $erasure->erase($reference, 5, 'mod'));
        $this->assertRefused(ContentNotFound::class, '', static fn (): int => $erasure->erase($reference, 0, 'mod'));
        $this->assertRefused(ContentNotFound::class, '', static fn (): int => $erasure->erase(ContentReference::of('example', '404'), 1, 'mod'));
        $this->assertRefused(InvalidContent::class, 'Who erases is 1 to 128 letters, digits, ".", "_", ":" or "-", starting with a letter or a digit.', static fn (): int => $erasure->erase($reference, 2, 'ada@example.org'));
        $this->assertRefused(InvalidContent::class, 'Who erases', static fn (): int => $erasure->erase($reference, 2, str_repeat('a', 129)));
        $this->assertRefused(InvalidContent::class, 'A request reference is 1 to 128', static fn (): int => $erasure->erase($reference, 2, 'mod', '-x'));
        $this->assertRefused(InvalidContent::class, 'A request reference', static fn (): int => $erasure->erase($reference, 2, 'mod', ''));

        self::assertSame([3, 2, 1], array_map(static fn (ArchivedVersion $published): int => $published->version, $this->archive($contents)->history($reference, Locale::fromString('fr'))), 'A refusal erases nothing.');
        self::assertGreaterThan(0, $erasure->erase($reference, 2, str_repeat('a', 128), '9Z.req_1:x-y'));
    }

    public function testAContentWithoutDraftHasNoVersionToErase(): void
    {
        $contents = new InMemoryContents();
        $reference = $contents->manager->create('example', 'fr', ['excerptTitle' => 'Un']);
        $root = $contents->roots->find($reference);
        self::assertNotNull($root);

        foreach ($contents->rows->findAll($root, Stage::Draft, Version::of(1)) as $row) {
            $contents->rows->remove($row);
        }

        $contents->rows->flush();

        $this->assertRefused(ContentNotFound::class, '', fn (): int => $this->erasure($contents)->erase($reference, 1, 'mod'));
    }

    public function testTheTrailRecordsTheErasureWithoutWhatWasErased(): void
    {
        $rows = new AuditRows();
        $audit = new AuditVersionErasures(new AuditTrail($rows, new JsonFields(), new MockClock('2026-12-02 11:00 UTC')), 'pages');

        $audit(new VersionErased('example:1', 2, 2, 3, 'mod', 'erasure-01'));
        $audit(new VersionErased('example:1', 1, 1, 0, 'mod'));

        $row = $rows->rows[0];
        self::assertSame(['pages', 'content.version.erased', 'mod', 'content', 'example:1'], [$row->segment, $row->facts->action, $row->facts->actor, $row->facts->subject?->type, $row->facts->subject?->id]);
        self::assertSame('{"copies":3,"request":"erasure-01","rows":2,"version":2}', $row->payload);
        self::assertSame('{"copies":0,"request":null,"rows":1,"version":1}', $rows->rows[1]->payload);
        self::assertSame('content', new ReflectionParameter([AuditVersionErasures::class, '__construct'], 'segment')->getDefaultValue());
    }

    /**
     * Version 1 published, version 2 published with the words to erase, version 3 live, version 4 a draft.
     *
     * @return array{InMemoryContents, ContentReference}
     */
    private function fourVersions(): array
    {
        $contents = new InMemoryContents();
        $reference = $contents->manager->create('example', 'fr', ['excerptTitle' => 'Un']);
        $contents->manager->publish($reference, 'fr');

        foreach ([self::SECRET, 'Trois'] as $title) {
            $contents->clock->modify('+1 day');
            $contents->manager->edit($reference, 'fr', ['excerptTitle' => $title]);
            $contents->manager->publish($reference, 'fr');
        }

        $contents->manager->edit($reference, 'fr', ['excerptTitle' => 'Quatre']);

        return [$contents, $reference];
    }

    private function erasure(InMemoryContents $contents): VersionErasure
    {
        return new VersionErasure($contents->roots, $contents->rows, $contents->transaction, $contents->dispatcher);
    }

    private function archive(InMemoryContents $contents): ContentArchive
    {
        return new ContentArchive($contents->roots, $contents->rows, $contents->aggregator, new ContentNormalizer([new ExcerptNormalizer()]), ['example']);
    }

    /**
     * @param class-string<Throwable> $class
     * @param callable(): mixed       $action
     */
    private function assertRefused(string $class, string $message, callable $action): void
    {
        try {
            $action();
        } catch (Throwable $throwable) {
            self::assertInstanceOf($class, $throwable);
            self::assertStringContainsString($message, $throwable->getMessage());

            return;
        }

        self::fail(\sprintf('Expected %s.', $class));
    }
}
