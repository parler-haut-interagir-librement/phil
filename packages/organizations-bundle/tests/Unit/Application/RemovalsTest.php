<?php

declare(strict_types=1);

namespace Phil\OrganizationsBundle\Tests\Unit\Application;

use Override;
use Phil\OrganizationsBundle\Application\DomainJoin;
use Phil\OrganizationsBundle\Application\Exception\DomainJoinRefused;
use Phil\OrganizationsBundle\Application\Exception\InvitationNotUsable;
use Phil\OrganizationsBundle\Application\Exception\PermissionDenied;
use Phil\OrganizationsBundle\Application\Invitations;
use Phil\OrganizationsBundle\Application\MemberErasure;
use Phil\OrganizationsBundle\Application\Members;
use Phil\OrganizationsBundle\Domain\Event\RemovalLifted;
use Phil\OrganizationsBundle\Domain\Model\Organization;
use Phil\OrganizationsBundle\Domain\Model\Removal;
use Phil\OrganizationsBundle\Domain\ValueObject\MemberId;
use Phil\OrganizationsBundle\Tests\Fixtures\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Members::class)]
#[CoversClass(Invitations::class)]
#[CoversClass(DomainJoin::class)]
#[CoversClass(DomainJoinRefused::class)]
#[CoversClass(InvitationNotUsable::class)]
#[CoversClass(MemberErasure::class)]
#[CoversClass(Removal::class)]
#[CoversClass(RemovalLifted::class)]
final class RemovalsTest extends TestCase
{
    private Stage $stage;

    private Organization $acme;

    private MemberId $ann;

    private MemberId $cam;

    #[Override]
    protected function setUp(): void
    {
        $this->stage = new Stage();
        $this->acme = $this->stage->acme();
        $this->ann = Stage::member('ann');
        $this->cam = Stage::member('cam');
        $this->stage->organizations->useDomain($this->acme->id, $this->ann, 'acme.org');
    }

    public function testAnOldInvitationNoLongerLetsAMemberRemovedBackIn(): void
    {
        $old = $this->stage->invitations->create($this->acme->id, $this->ann, ['member'], null, 5)->token;
        $this->stage->clock->sleep(60);
        $this->remove();

        $this->assertInvitationRefused($old);
        self::assertSame(0, $this->stage->invitations->invitations($this->acme->id)[0]->uses);
        self::assertSame('dan', $this->stage->invitations->accept($old, Stage::member('dan'))->memberId->value);
    }

    /**
     * @param int<1, 5> $uses
     */
    #[TestWith([1])]
    #[TestWith([5])]
    public function testAnInvitationMadeSinceDoesNotLetThemBackInUntilTheRemovalIsLifted(int $uses): void
    {
        $this->remove();
        $this->stage->clock->sleep(60);
        $new = $this->stage->invitations->create($this->acme->id, $this->ann, ['member'], null, $uses)->token;

        $this->assertInvitationRefused($new);
        self::assertSame(0, $this->stage->invitations->invitations($this->acme->id)[0]->uses);
        self::assertSame(['cam'], $this->removed());

        $this->stage->members->liftRemoval($this->acme->id, $this->ann, $this->cam);
        self::assertSame('cam', $this->stage->invitations->accept($new, $this->cam)->memberId->value);
    }

    public function testAnInvitationThatNoLongerHoldsSaysNothingOfTheRemoval(): void
    {
        $issued = $this->stage->invitations->create($this->acme->id, $this->ann, ['member']);
        $this->stage->invitations->revoke($this->acme->id, $issued->invitation->id, $this->ann);
        $this->remove();

        try {
            $this->stage->invitations->accept($issued->token, $this->cam);
            self::fail('A revoked invitation was used.');
        } catch (InvitationNotUsable $invitationNotUsable) {
            self::assertSame(InvitationNotUsable::REVOKED, $invitationNotUsable->reason);
            self::assertSame('This invitation cannot be used.', $invitationNotUsable->getMessage());
        }
    }

    public function testTheDomainNoLongerLetsAMemberRemovedBackIn(): void
    {
        $this->remove();
        $this->stage->clock->modify('+2 years');

        try {
            $this->stage->domainJoin()->join($this->acme->id, $this->cam, 'cam@acme.org');
            self::fail('A member removed came back by the domain.');
        } catch (DomainJoinRefused $domainJoinRefused) {
            self::assertSame('A member removed from the organization does not join it again by its domain.', $domainJoinRefused->getMessage());
        }

        self::assertNull($this->stage->members->membership($this->acme->id, $this->cam));
        self::assertSame('dan', $this->stage->domainJoin()->join($this->acme->id, Stage::member('dan'), 'dan@acme.org')->memberId->value);
    }

    public function testARemovalLiftedLetsThemBackIn(): void
    {
        $old = $this->stage->invitations->create($this->acme->id, $this->ann, ['member'], null, 5)->token;
        $this->remove();
        $this->stage->events->clear();

        $lifted = [new RemovalLifted($this->acme->id->value, 'cam', 'bob')];
        $this->stage->members->liftRemoval($this->acme->id, Stage::member('bob'), $this->cam);
        self::assertEquals($lifted, $this->stage->events->events);
        $this->stage->members->liftRemoval($this->acme->id, Stage::member('bob'), $this->cam);
        self::assertEquals($lifted, $this->stage->events->events);
        self::assertNull($this->stage->members->membership($this->acme->id, $this->cam));
        self::assertSame('cam', $this->stage->invitations->accept($old, $this->cam)->memberId->value);
    }

    public function testOnlyAMemberWhoManagesMembersLiftsARemoval(): void
    {
        $this->remove();
        $this->stage->members->add($this->acme->id, $this->ann, Stage::member('dan'), ['member']);

        try {
            $this->stage->members->liftRemoval($this->acme->id, Stage::member('dan'), $this->cam);
            self::fail('A plain member lifted a removal.');
        } catch (PermissionDenied) {
        }

        self::assertCount(1, $this->stage->members->removals($this->acme->id));
    }

    public function testAMemberAddedBackIsNoLongerKeptOut(): void
    {
        $this->remove();
        $this->stage->members->add($this->acme->id, $this->ann, $this->cam, ['member']);
        $this->stage->members->leave($this->acme->id, $this->cam);

        self::assertSame('cam', $this->stage->domainJoin()->join($this->acme->id, $this->cam, 'cam@acme.org')->memberId->value);
    }

    public function testAMemberWhoLeavesIsNotKeptOut(): void
    {
        $this->stage->members->leave($this->acme->id, $this->cam);
        $this->stage->members->remove($this->acme->id, Stage::member('bob'), Stage::member('bob'));

        self::assertSame([], $this->stage->members->removals($this->acme->id));
        self::assertSame('cam', $this->stage->domainJoin()->join($this->acme->id, $this->cam, 'cam@acme.org')->memberId->value);
    }

    public function testTheRemovalsAreListedByMember(): void
    {
        $this->remove();
        $this->stage->members->remove($this->acme->id, $this->ann, Stage::member('bob'));

        self::assertSame(['bob', 'cam'], $this->removed());
        self::assertSame(['bob'], $this->removed(1));
        self::assertSame(['cam'], $this->removed(100, 'bob'));
        self::assertSame($this->stage->clock->now()->getTimestamp(), $this->stage->members->removals($this->acme->id)[0]->removedAt->getTimestamp());
    }

    public function testAPageHoldsAHundredRemovals(): void
    {
        for ($number = 0; $number <= 100; ++$number) {
            $this->stage->store->saveRemoval(Removal::of($this->acme->id, Stage::member('m'.$number), $this->stage->clock->now()));
        }

        self::assertCount(100, $this->stage->members->removals($this->acme->id));
    }

    public function testAnErasureForgetsTheRemovalsOfTheMemberOnly(): void
    {
        $other = $this->stage->organizations->create('Other', $this->ann);
        $this->stage->members->add($other->id, $this->ann, $this->cam, ['member']);
        $this->stage->members->remove($other->id, $this->ann, $this->cam);
        $this->remove();
        $this->stage->members->remove($this->acme->id, $this->ann, Stage::member('bob'));

        $this->stage->erasure->erase($this->cam);

        self::assertSame([], $this->stage->store->removalsOf($this->cam));
        self::assertSame(['bob'], $this->removed());
    }

    private function remove(): void
    {
        $this->stage->members->remove($this->acme->id, $this->ann, $this->cam);
    }

    private function assertInvitationRefused(string $token): void
    {
        try {
            $this->stage->invitations->accept($token, $this->cam);
            self::fail('A member removed came back by an invitation.');
        } catch (InvitationNotUsable $invitationNotUsable) {
            self::assertSame(InvitationNotUsable::REMOVED, $invitationNotUsable->reason);
            self::assertSame('This member was removed from the organization: no invitation lets them back in until someone who manages its members lifts the removal or adds them.', $invitationNotUsable->getMessage());
        }

        self::assertNull($this->stage->members->membership($this->acme->id, $this->cam));
    }

    /**
     * @param int<1, 1000> $limit
     *
     * @return list<string>
     */
    private function removed(int $limit = 100, ?string $after = null): array
    {
        return array_map(static fn (Removal $removal): string => $removal->memberId->value, $this->stage->members->removals($this->acme->id, $limit, $after));
    }
}
