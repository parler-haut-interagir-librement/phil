<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Tests\Functional\App;

use DateTimeImmutable;
use Override;
use Phil\UserListsBundle\Application\Contract\ListFeedInterface;
use Phil\UserListsBundle\Application\Contract\MemberDirectoryInterface;
use Phil\UserListsBundle\Application\ListFeedItem;
use Phil\UserListsBundle\Application\ListFeedPage;
use Phil\UserListsBundle\Application\ListFeedQuery;
use Phil\UserListsBundle\Application\MemberCard;

/**
 * The members of the application, everyone but `ghost`, and what they published: a post each.
 */
final readonly class People implements ListFeedInterface, MemberDirectoryInterface
{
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
    public function page(ListFeedQuery $query): ListFeedPage
    {
        $from = (int) $query->after;
        $shown = \array_slice($query->members, $from, $query->limit);

        return new ListFeedPage(
            array_map(static fn (string $member): ListFeedItem => new ListFeedItem($member, '/posts/'.rawurlencode($member), 'News of '.$member, new DateTimeImmutable('2026-12-26 08:00:00 UTC'), 'An excerpt'), $shown),
            $from + $query->limit < \count($query->members) ? (string) ($from + $query->limit) : null,
        );
    }
}
