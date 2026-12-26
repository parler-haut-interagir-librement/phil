<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Tests\Functional\App;

use Override;
use Phil\CuratedLists\Contract\ItemPresenterInterface;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ItemView;
use Phil\CuratedListsBundle\Application\Contract\MemberDirectoryInterface;
use Phil\CuratedListsBundle\Application\Contract\MemberFinderInterface;
use Phil\CuratedListsBundle\Application\MemberCard;

/**
 * The games of the application, every one but `secret`, and its members, everyone but `ghost`, found by their name.
 */
final readonly class Community implements ItemPresenterInterface, MemberDirectoryInterface, MemberFinderInterface
{
    #[Override]
    public function present(ItemRef $item): ?ItemView
    {
        return 'secret' === $item->id ? null : new ItemView('go' === $item->id ? 'لعبة' : ucfirst($item->id), 'https://example.com/games/'.rawurlencode($item->id));
    }

    #[Override]
    public function cards(array $members, ?string $viewer): array
    {
        $cards = [];

        foreach (array_diff($members, ['ghost']) as $member) {
            $cards[$member] = new MemberCard('layla' === $member ? 'ليلى' : ucfirst($member), '/members/'.rawurlencode($member));
        }

        return $cards;
    }

    #[Override]
    public function find(string $name, string $viewer): ?string
    {
        $member = strtolower($name);

        return \in_array($member, ['ada', 'bob', 'cleo', 'layla', 'ghost'], true) ? $member : null;
    }
}
