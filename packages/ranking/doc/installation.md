# Installation

```sh
composer require phil/ranking
```

The package needs PHP 8.5 or later and nothing else.

## A first sorted list

The application reads its entries where it keeps them — threads, ideas, questions, roadmap items — and gives the
ranker one `Entry` per item, with the signals it knows:

```php
use Phil\Ranking\Entry;
use Phil\Ranking\Ranker;
use Phil\Ranking\RankingPolicy;
use Phil\Ranking\Sort;

$ranker = new Ranker(new RankingPolicy(halfLifeHours: 12.0, bumpWindowHours: 48.0));

$entry = new Entry(
    id: 'idea-17',                           // the application's identifier, 1 to 255 bytes
    upvotes: 25,
    downvotes: 4,
    publishedAt: $idea->publishedAt,
    lastActivityAt: $idea->lastCommentAt,    // null when nobody has answered
    communityMembers: $group->activeMembers, // for the scaled sort; 0 when unknown
);

$ranked = $ranker->rank(Sort::Active, $entries, new DateTimeImmutable());
```

Each `Ranked` holds the entry, its key and its position from 1. The sort that a member picks reads well from a query
string: `Sort::tryFrom($request->query->getString('sort'))` gives `null` for an unknown value, and `Period::tryFrom()`
does the same for the period.

`Ranker` keeps no state between two calls: one instance serves every request of a long-running worker.

A list too long to sort in memory is sorted by the database instead, on keys the application stores, as
[stored keys](stored-keys.md) describes.
