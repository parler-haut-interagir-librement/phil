<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Tests\Unit\Fixture;

use Override;
use Phil\CuratedListsBundle\Application\Contract\MemberDirectoryInterface;
use Phil\CuratedListsBundle\Application\MemberCard;

/**
 * A directory that gives everyone a name and a profile but the members it hides, and keeps what it was asked.
 */
final class Members implements MemberDirectoryInterface
{
    /** @var list<array{list<string>, ?string}> */
    public array $asked = [];

    /**
     * @param list<string>             $hidden
     * @param array<array-key, string> $names  the names that are not the identifier in capitals
     */
    public function __construct(
        public array $hidden = [],
        private readonly array $names = [],
    ) {
    }

    #[Override]
    public function cards(array $members, ?string $viewer): array
    {
        $this->asked[] = [$members, $viewer];
        $cards = [];

        foreach (array_diff($members, $this->hidden) as $member) {
            $cards[$member] = new MemberCard($this->names[$member] ?? strtoupper($member), '/members/'.rawurlencode($member));
        }

        return $cards;
    }
}
