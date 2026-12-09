<?php

declare(strict_types=1);

namespace Phil\UserLists\Tests\Unit\Fixture;

use Phil\UserLists\Contract\MembershipPolicyInterface;

/**
 * Refuses the members it names, and keeps every question it was asked, in order.
 */
final class RefusingPolicy implements MembershipPolicyInterface
{
    /** @var list<array{string, string}> */
    public array $asked = [];

    /**
     * @param list<string> $refused
     */
    public function __construct(private readonly array $refused)
    {
    }

    public function mayAdd(string $owner, string $member): bool
    {
        $this->asked[] = [$owner, $member];

        return !\in_array($member, $this->refused, true);
    }
}
