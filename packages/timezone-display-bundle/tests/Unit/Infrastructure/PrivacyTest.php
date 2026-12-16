<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Tests\Unit\Infrastructure;

use DateTimeZone;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\TimezoneDisplayBundle\Infrastructure\Memory\InMemoryAccountTimeZoneStore;
use Phil\TimezoneDisplayBundle\Infrastructure\Privacy\TimezoneDisplayPrivacy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TimezoneDisplayPrivacy::class)]
final class PrivacyTest extends TestCase
{
    public function testTheModule(): void
    {
        self::assertSame('timezone_display', new TimezoneDisplayPrivacy(new InMemoryAccountTimeZoneStore())->module()->value);
    }

    public function testTheExportGivesTheZoneAndTheRefusal(): void
    {
        $store = new InMemoryAccountTimeZoneStore();
        $store->save('ada', new DateTimeZone('Europe/Paris'));
        $store->decline('bob');

        $privacy = new TimezoneDisplayPrivacy($store);

        self::assertSame(['time_zone' => 'Europe/Paris', 'offer_declined' => false], $privacy->export(DataSubject::fromString('ada')));
        self::assertSame(['time_zone' => null, 'offer_declined' => true], $privacy->export(DataSubject::fromString('bob')));
        self::assertSame([], $privacy->export(DataSubject::fromString('carol')));
    }

    public function testTheErasureDeletesTheAccountsRowAndReportsTheSameWhenRunAgain(): void
    {
        $store = new InMemoryAccountTimeZoneStore();
        $store->save('ada', new DateTimeZone('Europe/Paris'));
        $store->decline('ada');
        $store->save('bob', new DateTimeZone('Asia/Tokyo'));

        $privacy = new TimezoneDisplayPrivacy($store);

        $report = $privacy->erase(DataSubject::fromString('ada'));

        self::assertEquals(['phil_timezone_display_accounts' => ErasureEffect::Deleted], $report->effects);
        self::assertSame([], $privacy->export(DataSubject::fromString('ada')));
        self::assertSame('Asia/Tokyo', $store->zoneOf('bob')?->getName());
        self::assertEquals($report, $privacy->erase(DataSubject::fromString('ada')));
    }
}
