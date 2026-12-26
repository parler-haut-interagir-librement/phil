<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Application;

use Override;
use Phil\UserLists\Contract\MembershipPolicyInterface;

/**
 * The rules of the configuration together: a member goes on a list only when every one of them allows it, read in the
 * order configured and no further than the first refusal.
 */
final readonly class AllMembershipRules implements MembershipPolicyInterface
{
    /** @var array<array-key, MembershipPolicyInterface> */
    private array $rules;

    public function __construct(MembershipPolicyInterface ...$rules)
    {
        $this->rules = $rules;
    }

    #[Override]
    public function mayAdd(string $owner, string $member): bool
    {
        return array_all($this->rules, static fn (MembershipPolicyInterface $rule): bool => $rule->mayAdd($owner, $member));
    }
}
