<?php

declare(strict_types=1);

namespace Phil\UserLists\Tests\Unit;

use DateTimeImmutable;
use Phil\UserLists\Event\ListCreated;
use Phil\UserLists\Event\ListDeleted;
use Phil\UserLists\Event\ListUpdated;
use Phil\UserLists\Event\MemberAdded;
use Phil\UserLists\Event\MemberRemoved;
use Phil\UserLists\ListDefinition;
use Phil\UserLists\UserList;
use Phil\UserLists\Visibility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(UserList::class)]
#[CoversClass(ListCreated::class)]
#[CoversClass(ListUpdated::class)]
#[CoversClass(ListDeleted::class)]
#[CoversClass(MemberAdded::class)]
#[CoversClass(MemberRemoved::class)]
final class UserListTest extends TestCase
{
    public function testAPrivateListIsVisibleToItsOwnerOnly(): void
    {
        $list = $this->list(Visibility::Private);

        self::assertFalse($list->isShared());
        self::assertTrue($list->isVisibleTo('ada'));
        self::assertFalse($list->isVisibleTo('bob'));
        self::assertFalse($list->isVisibleTo(null));
    }

    public function testASharedListIsVisibleToAnyone(): void
    {
        $list = $this->list(Visibility::Shared);

        self::assertTrue($list->isShared());
        self::assertTrue($list->isVisibleTo('ada'));
        self::assertTrue($list->isVisibleTo('bob'));
        self::assertTrue($list->isVisibleTo(null));
    }

    public function testANewDefinitionKeepsTheIdentityAndTheBirthOfTheList(): void
    {
        $list = $this->list(Visibility::Private);
        $at = new DateTimeImmutable('2026-12-05 09:00:00+00:00');
        $changed = $list->withDefinition(new ListDefinition('Friends'), $at);

        self::assertSame('01JFZZZZZZZZZZZZZZZZZZZZZZ', $changed->id);
        self::assertSame('ada', $changed->owner);
        self::assertSame('Friends', $changed->definition->title);
        self::assertSame($list->createdAt, $changed->createdAt);
        self::assertSame($at, $changed->updatedAt);
        self::assertSame('Players', $list->definition->title);
    }

    public function testAListExportsItsDefinitionAndItsMoments(): void
    {
        self::assertSame([
            'id' => '01JFZZZZZZZZZZZZZZZZZZZZZZ',
            'created_at' => '2026-12-04T10:00:00+00:00',
            'updated_at' => '2026-12-04T11:30:00+00:00',
            'title' => 'Players',
            'description' => '',
            'visibility' => 'shared',
            'exclusive' => false,
            'replies_policy' => 'list',
        ], $this->list(Visibility::Shared)->toArray());
    }

    public function testTheEventsCarryIdentifiersOnly(): void
    {
        $created = new ListCreated('ada', 'L');
        $updated = new ListUpdated('ada', 'L');
        $deleted = new ListDeleted('ada', 'L');
        $added = new MemberAdded('ada', 'L', 'bob');
        $removed = new MemberRemoved('ada', 'L', 'bob');

        self::assertSame(['ada', 'L'], [$created->owner, $created->list]);
        self::assertSame(['ada', 'L'], [$updated->owner, $updated->list]);
        self::assertSame(['ada', 'L'], [$deleted->owner, $deleted->list]);
        self::assertSame(['ada', 'L', 'bob'], [$added->owner, $added->list, $added->member]);
        self::assertSame(['ada', 'L', 'bob'], [$removed->owner, $removed->list, $removed->member]);
    }

    private function list(Visibility $visibility): UserList
    {
        return new UserList(
            '01JFZZZZZZZZZZZZZZZZZZZZZZ',
            'ada',
            new ListDefinition('Players', visibility: $visibility),
            new DateTimeImmutable('2026-12-04 10:00:00+00:00'),
            new DateTimeImmutable('2026-12-04 11:30:00+00:00'),
        );
    }
}
