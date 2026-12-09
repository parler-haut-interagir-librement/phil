<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Tests\Unit\Fixture;

use Phil\CuratedLists\Contract\ContributionPolicyInterface;
use Phil\CuratedLists\CuratedList;

/**
 * Refuses the members it names, and keeps every question it was asked, in order.
 */
final class RefusingPolicy implements ContributionPolicyInterface
{
    /** @var list<array{string, string}> member and list */
    public array $asked = [];

    /**
     * @param list<string> $refused
     */
    public function __construct(private readonly array $refused)
    {
    }

    public function mayContribute(string $member, CuratedList $list): bool
    {
        $this->asked[] = [$member, $list->id];

        return !\in_array($member, $this->refused, true);
    }
}
