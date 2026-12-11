<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Tests\Unit\Domain;

use InvalidArgumentException;
use Phil\ChatCommunity\Domain\Roles\RoleChanges;
use Phil\ChatCommunity\Domain\Roles\RoleMapping;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RoleMapping::class)]
#[CoversClass(RoleChanges::class)]
final class RolesTest extends TestCase
{
    public function testManagedRolesAreThoseTheMappingNames(): void
    {
        self::assertSame(['1', '2', '3', '4'], $this->mapping()->managedRoles());
        self::assertSame([], new RoleMapping([])->managedRoles());
    }

    public function testSiteRolesGiveTheirServerRoles(): void
    {
        self::assertSame(['1', '2', '3'], $this->mapping()->serviceRolesFor(['member', 'organizer', 'unknown']));
        self::assertSame(['2', '3', '1'], $this->mapping()->serviceRolesFor(['organizer', 'volunteer', 'member']));
        self::assertSame([], $this->mapping()->serviceRolesFor([]));
    }

    public function testChangesAddWhatIsMissingAndRemoveOnlyManagedRolesNoLongerEarned(): void
    {
        $changes = $this->mapping()->changes(['member'], ['3', '99']);

        self::assertSame(['1'], $changes->added);
        self::assertSame(['3'], $changes->removed);
        self::assertFalse($changes->isEmpty());
    }

    public function testAMemberAlreadyInStepNeedsNoChange(): void
    {
        $changes = $this->mapping()->changes(['organizer'], ['2', '3', '99']);

        self::assertSame([], $changes->added);
        self::assertSame([], $changes->removed);
        self::assertTrue($changes->isEmpty());
    }

    public function testChangesAreListsWithoutGaps(): void
    {
        $changes = $this->mapping()->changes(['organizer'], ['99', '1', '7']);

        self::assertSame(['2', '3'], $changes->added);
        self::assertSame(['1'], $changes->removed);
        self::assertSame(['3'], $this->mapping()->changes(['organizer'], ['2'])->added);
    }

    public function testReversedChangesUndoThem(): void
    {
        $reversed = new RoleChanges(['1'], ['2'])->reversed();

        self::assertSame(['2'], $reversed->added);
        self::assertSame(['1'], $reversed->removed);
        self::assertFalse(new RoleChanges([], ['2'])->isEmpty());
    }

    public function testAMappedRoleNeedsANameAndAnId(): void
    {
        try {
            new RoleMapping(['' => ['1']]);
            self::fail('A site role without a name is refused.');
        } catch (InvalidArgumentException) {
        }

        $this->expectException(InvalidArgumentException::class);
        new RoleMapping(['member' => ['1', '']]);
    }

    private function mapping(): RoleMapping
    {
        return new RoleMapping(['member' => ['1'], 'organizer' => ['2', '3'], 'volunteer' => ['3'], 'host' => ['2', '4']]);
    }
}
