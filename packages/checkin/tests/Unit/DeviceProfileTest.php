<?php

declare(strict_types=1);

namespace Phil\Checkin\Tests\Unit;

use Phil\Checkin\DeviceAction;
use Phil\Checkin\DeviceProfile;
use Phil\Checkin\Direction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DeviceProfile::class)]
#[CoversClass(DeviceAction::class)]
final class DeviceProfileTest extends TestCase
{
    public function testEachProfileHoldsAClosedListOfActions(): void
    {
        self::assertSame([DeviceAction::CheckIn], DeviceProfile::Kiosk->actions());
        self::assertSame([DeviceAction::CheckIn, DeviceAction::CheckOut, DeviceAction::WorkOffline, DeviceAction::ShowHolder], DeviceProfile::Scanner->actions());
        self::assertSame(DeviceAction::cases(), DeviceProfile::Desk->actions());
    }

    public function testAKioskNeverSearchesByNameNorShowsAHolderNorSeesThemOutNorWorksOffline(): void
    {
        self::assertTrue(DeviceProfile::Kiosk->allows(DeviceAction::CheckIn));
        self::assertFalse(DeviceProfile::Kiosk->allows(DeviceAction::WorkOffline));
        self::assertFalse(DeviceProfile::Kiosk->allows(DeviceAction::SearchByName));
        self::assertFalse(DeviceProfile::Kiosk->allows(DeviceAction::ShowHolder));
        self::assertFalse(DeviceProfile::Kiosk->allows(DeviceAction::CheckOut));
    }

    public function testOnlyTheDeskSearchesByName(): void
    {
        self::assertSame([DeviceProfile::Desk], array_values(array_filter(DeviceProfile::cases(), static fn (DeviceProfile $profile): bool => $profile->allows(DeviceAction::SearchByName))));
    }

    public function testAScanAsksForTheActionOfItsDirection(): void
    {
        self::assertSame(DeviceAction::CheckIn, DeviceAction::scan(Direction::In));
        self::assertSame(DeviceAction::CheckOut, DeviceAction::scan(Direction::Out));
    }

    public function testTheProfilesAndActionsAreNamedForTheConfiguration(): void
    {
        self::assertSame(['kiosk', 'scanner', 'desk'], array_column(DeviceProfile::cases(), 'value'));
        self::assertSame(['check_in', 'check_out', 'work_offline', 'show_holder', 'search_by_name'], array_column(DeviceAction::cases(), 'value'));
    }
}
