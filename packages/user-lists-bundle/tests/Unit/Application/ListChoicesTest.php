<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Tests\Unit\Application;

use Phil\UserLists\Contract\MembershipPolicyInterface;
use Phil\UserLists\Exception\ListNotFound;
use Phil\UserLists\Exception\MemberRefused;
use Phil\UserLists\InMemoryUserListsStore;
use Phil\UserLists\ListDefinition;
use Phil\UserLists\UserList;
use Phil\UserListsBundle\Application\ListChoices;
use Phil\UserListsBundle\Tests\Unit\Fixture\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ListChoices::class)]
final class ListChoicesTest extends TestCase
{
    public function testOnlyTheBoxesChangedAreWritten(): void
    {
        $stage = new Stage();
        $kept = $stage->list('ada', 'Kept', 'bob');
        $left = $stage->list('ada', 'Left', 'bob');
        $joined = $stage->list('ada', 'Joined');
        $elsewhere = $stage->list('ada', 'Changed from another page');
        // Ticked on the page, and taken off from another one meanwhile: the owner did not touch its box here.
        $gone = $stage->list('ada', 'Taken off meanwhile');
        $stage->lists->add('ada', $elsewhere->id, 'bob');

        new ListChoices($stage->lists)->choose('ada', 'bob', [$kept->id, $left->id, $gone->id], [$kept->id, $gone->id, $joined->id]);

        self::assertSame([$kept->id, $joined->id, $elsewhere->id], $this->on($stage, 'bob'));
    }

    public function testANewListTakesTheMember(): void
    {
        $stage = new Stage();

        new ListChoices($stage->lists)->choose('ada', 'bob', [], [], new ListDefinition('Players'));

        $lists = $stage->lists->listsContaining('ada', 'bob');
        self::assertCount(1, $lists);
        self::assertSame('Players', $lists[0]->definition->title);
    }

    public function testARefusalKeepsTheListsTheMemberIsOnAndNoNewOne(): void
    {
        $policy = self::createStub(MembershipPolicyInterface::class);
        $policy->method('mayAdd')->willReturn(true, false);
        $stage = new Stage(policy: $policy);
        $left = $stage->list('ada', 'Left', 'bob');

        try {
            new ListChoices($stage->lists)->choose('ada', 'bob', [$left->id], [], new ListDefinition('Players'));
            self::fail('The member is refused.');
        } catch (MemberRefused) {
            self::assertSame([$left->id], $this->on($stage, 'bob'));
            self::assertCount(1, $stage->lists->listsOf('ada'));
        }
    }

    public function testTheAdditionsMadeBeforeARefusalStay(): void
    {
        $policy = self::createStub(MembershipPolicyInterface::class);
        $policy->method('mayAdd')->willReturn(true, true, false);
        $stage = new Stage(policy: $policy);
        $left = $stage->list('ada', 'Left', 'bob');
        $first = $stage->list('ada', 'First');
        $second = $stage->list('ada', 'Second');

        try {
            new ListChoices($stage->lists)->choose('ada', 'bob', [$left->id], [$first->id, $second->id]);
            self::fail('The member is refused.');
        } catch (MemberRefused) {
            self::assertSame([$left->id, $first->id], $this->on($stage, 'bob'));
        }
    }

    public function testAListDeletedMeanwhileNoLongerHoldsTheMember(): void
    {
        $stage = new Stage();
        $gone = $stage->list('ada', 'Gone', 'bob');
        $left = $stage->list('ada', 'Left', 'bob');
        $stage->store->before('find', static function (InMemoryUserListsStore $store) use ($gone): void {
            $store->delete($gone->id);
        });

        new ListChoices($stage->lists)->choose('ada', 'bob', [$gone->id, $left->id], []);

        self::assertSame([], $this->on($stage, 'bob'));
    }

    public function testAListDeletedMeanwhileTakesNobody(): void
    {
        $stage = new Stage();
        $gone = $stage->list('ada', 'Gone');
        $stage->lists->delete('ada', $gone->id);

        $this->expectException(ListNotFound::class);

        new ListChoices($stage->lists)->choose('ada', 'bob', [], [$gone->id]);
    }

    /**
     * @return list<string>
     */
    private function on(Stage $stage, string $member): array
    {
        return array_map(static fn (UserList $list): string => $list->id, $stage->lists->listsContaining('ada', $member));
    }
}
