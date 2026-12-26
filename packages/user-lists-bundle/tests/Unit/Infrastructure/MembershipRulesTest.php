<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Tests\Unit\Infrastructure;

use ArrayObject;
use Override;
use Phil\UserBlocks\InMemoryUserBlocksStore;
use Phil\UserBlocks\UserBlocks;
use Phil\UserLists\Contract\MembershipPolicyInterface;
use Phil\UserListsBundle\Application\AllMembershipRules;
use Phil\UserListsBundle\Infrastructure\Policy\NotBlockedPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(AllMembershipRules::class)]
#[CoversClass(NotBlockedPolicy::class)]
final class MembershipRulesTest extends TestCase
{
    public function testABlockEitherWayRefusesTheMember(): void
    {
        $blocks = new UserBlocks(new InMemoryUserBlocksStore(), new MockClock());
        $policy = new NotBlockedPolicy($blocks);
        $blocks->block('owner', 'blocked');
        $blocks->block('blocker', 'owner');

        self::assertTrue($policy->mayAdd('owner', 'anyone'));
        self::assertFalse($policy->mayAdd('owner', 'blocked'));
        self::assertFalse($policy->mayAdd('owner', 'blocker'));
    }

    public function testAMuteOrAnIgnoreRefusesNoList(): void
    {
        $blocks = new UserBlocks(new InMemoryUserBlocksStore(), new MockClock());
        $policy = new NotBlockedPolicy($blocks);
        $blocks->mute('owner', 'muted');
        $blocks->ignore('ignorer', 'owner');

        self::assertTrue($policy->mayAdd('owner', 'muted'));
        self::assertTrue($policy->mayAdd('owner', 'ignorer'));
    }

    public function testAMemberUserBlocksCannotNameIsRefused(): void
    {
        $policy = new NotBlockedPolicy(new UserBlocks(new InMemoryUserBlocksStore(), new MockClock()));

        self::assertFalse($policy->mayAdd('owner', 'someone@example.com'));
    }

    public function testEveryRuleMustAllowTheMember(): void
    {
        $yes = $this->rule(true);
        $no = $this->rule(false);

        self::assertTrue(new AllMembershipRules()->mayAdd('owner', 'member'));
        self::assertTrue(new AllMembershipRules($yes, $yes)->mayAdd('owner', 'member'));
        self::assertFalse(new AllMembershipRules($yes, $no)->mayAdd('owner', 'member'));
        self::assertFalse(new AllMembershipRules($no, $yes)->mayAdd('owner', 'member'));
    }

    public function testTheRulesStopAtTheFirstRefusal(): void
    {
        $asked = new ArrayObject();

        new AllMembershipRules($this->rule(true, $asked, 'first'), $this->rule(false, $asked, 'second'), $this->rule(true, $asked, 'third'))->mayAdd('owner', 'member');

        self::assertSame(['first', 'second'], $asked->getArrayCopy());
    }

    /**
     * @param ArrayObject<int, string>|null $asked where the rule writes its name each time it is read
     */
    private function rule(bool $answer, ?ArrayObject $asked = null, string $name = ''): MembershipPolicyInterface
    {
        return new readonly class($answer, $asked, $name) implements MembershipPolicyInterface {
            /**
             * @param ArrayObject<int, string>|null $asked
             */
            public function __construct(private bool $answer, private ?ArrayObject $asked, private string $name)
            {
            }

            #[Override]
            public function mayAdd(string $owner, string $member): bool
            {
                $this->asked?->append($this->name);

                return $this->answer;
            }
        };
    }
}
