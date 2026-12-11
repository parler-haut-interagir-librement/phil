<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Tests\Unit\Infrastructure\Privacy;

use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\SeriesBundle\Infrastructure\Memory\InMemorySeriesRepository;
use Phil\SeriesBundle\Infrastructure\Privacy\SeriesPrivacy;
use Phil\SeriesBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SeriesPrivacy::class)]
final class SeriesPrivacyTest extends TestCase
{
    public function testTheReaderIsExportedThenErasedAndTheReportStaysTheSame(): void
    {
        $world = new World(new InMemorySeriesRepository());
        [$series] = $world->series('Algebra', 'l1', 'l2');
        $world->reading->start('bob', $series);
        $world->reading->markRead('bob', World::lesson('l1'));

        $privacy = new SeriesPrivacy($world->privacy);

        self::assertSame('series', $privacy->module()->value);
        self::assertSame([
            'starts' => [['series_id' => $series, 'started_at' => '2026-12-03T10:00:00+00:00']],
            'readings' => [['target_type' => 'lesson', 'target_id' => 'l1', 'read_at' => '2026-12-03T10:00:00+00:00']],
        ], $privacy->export(DataSubject::fromString('bob')));

        $report = $privacy->erase(DataSubject::fromString('bob'));

        self::assertSame(['phil_series_start' => ErasureEffect::Deleted, 'phil_series_reading' => ErasureEffect::Deleted], $report->effects);
        self::assertSame([], $privacy->export(DataSubject::fromString('bob')));
        self::assertEquals($report, $privacy->erase(DataSubject::fromString('bob')));
    }

    public function testOnlyWhatTheMemberHasIsExported(): void
    {
        $world = new World(new InMemorySeriesRepository());
        [$series] = $world->series('Algebra', 'l1');
        $world->reading->start('bob', $series);

        self::assertSame(['starts' => [['series_id' => $series, 'started_at' => '2026-12-03T10:00:00+00:00']]], new SeriesPrivacy($world->privacy)->export(DataSubject::fromString('bob')));
    }

    public function testASubjectThatCannotBeAMemberHasNothingHere(): void
    {
        $world = new World(new InMemorySeriesRepository());
        $privacy = new SeriesPrivacy($world->privacy);

        self::assertSame([], $privacy->export(DataSubject::fromString('bob@example.org')));
        self::assertSame('series', $privacy->erase(DataSubject::fromString('bob@example.org'))->module->value);
    }
}
