<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Tests\Unit\Application;

use Phil\Spaces\Exception\InvalidSpace;
use Phil\SpacesBundle\Application\Exception\DuplicateSpaceKind;
use Phil\SpacesBundle\Application\SpaceKinds;
use Phil\SpacesBundle\Tests\Unit\Fixture\Clubs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SpaceKinds::class)]
#[CoversClass(DuplicateSpaceKind::class)]
final class SpaceKindsTest extends TestCase
{
    public function testEachKindIsFoundByItsName(): void
    {
        $kinds = new SpaceKinds([$group = new Clubs(), $course = new Clubs('course')]);

        self::assertSame([$group, $course, null], [$kinds->find('group'), $kinds->find('course'), $kinds->find('Group')]);
        self::assertNull(new SpaceKinds([])->find('group'));
    }

    public function testTwoServicesDescribeTheSameKind(): void
    {
        $this->expectExceptionObject(new DuplicateSpaceKind('Two services describe the kind of space "group": keep one.'));
        new SpaceKinds([new Clubs(), new Clubs('course'), new Clubs()]);
    }

    public function testANameNoSpaceCanCarry(): void
    {
        $this->expectException(InvalidSpace::class);
        new SpaceKinds([new Clubs('Book club')]);
    }
}
