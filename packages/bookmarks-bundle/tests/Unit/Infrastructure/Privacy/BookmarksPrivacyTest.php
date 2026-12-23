<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Tests\Unit\Infrastructure\Privacy;

use DateTimeImmutable;
use Phil\BookmarksBundle\Application\BookmarkMaintenance;
use Phil\BookmarksBundle\Infrastructure\Privacy\BookmarksPrivacy;
use Phil\BookmarksBundle\Tests\Unit\Fixture\World;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BookmarksPrivacy::class)]
#[CoversClass(BookmarkMaintenance::class)]
final class BookmarksPrivacyTest extends TestCase
{
    public function testTheMemberIsExportedThenErasedAndTheReportStaysTheSame(): void
    {
        $world = new World();
        $list = $world->lists->create('ana', 'Exam');
        $world->lists->share('ana', $list->id());
        $bookmark = $world->add('ana', World::lesson('1'), 'Vectors');
        $world->add('bob', World::lesson('1'), 'Vectors');
        $world->bookmarks->file('ana', $bookmark->id(), $list->id());
        $world->bookmarks->remind('ana', $bookmark->id(), new DateTimeImmutable('2026-12-02 11:00 UTC'));
        $world->clock->modify('2026-12-02 12:00 UTC');
        $world->reminders->sendDue();

        $privacy = new BookmarksPrivacy($world->maintenance);
        $ana = DataSubject::fromString('ana');

        self::assertSame('bookmarks', $privacy->module()->value);
        self::assertSame([
            'lists' => [['name' => 'Exam', 'shared_at' => '2026-12-02T10:00:00+00:00', 'created_at' => '2026-12-02T10:00:00+00:00']],
            'bookmarks' => [[
                'target_type' => 'lesson',
                'target_id' => '1',
                'label' => 'Vectors',
                'note' => '',
                'list' => 'Exam',
                'remind_at' => null,
                'reminded_at' => '2026-12-02T12:00:00+00:00',
                'target_removed_at' => null,
                'created_at' => '2026-12-02T10:00:00+00:00',
            ]],
        ], $privacy->export($ana));

        $report = $privacy->erase($ana);

        self::assertSame(['phil_bookmark' => ErasureEffect::Deleted, 'phil_bookmark_list' => ErasureEffect::Deleted], $report->effects);
        self::assertSame([], $privacy->export($ana));
        self::assertSame(1, $world->bookmarks->count('bob'));
        self::assertEquals($report, $privacy->erase($ana));
    }

    public function testOnlyWhatTheMemberHasIsExported(): void
    {
        $world = new World();
        $world->lists->create('ana', 'Exam');

        self::assertSame(
            ['lists' => [['name' => 'Exam', 'shared_at' => null, 'created_at' => '2026-12-02T10:00:00+00:00']]],
            new BookmarksPrivacy($world->maintenance)->export(DataSubject::fromString('ana')),
        );
    }

    public function testASubjectThatCannotBeAMemberHasNothingHere(): void
    {
        $privacy = new BookmarksPrivacy(new World()->maintenance);
        $address = DataSubject::fromString('ana@example.org');

        self::assertSame([], $privacy->export($address));
        self::assertSame('bookmarks', $privacy->erase($address)->module->value);
    }
}
