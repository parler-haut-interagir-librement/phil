# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network: the identifiers and items, the
strict reading of a list and its bounds, who sees, fills and changes a list under each access, the invitations and the
collaborators, the entries added, annotated, moved and removed, the contribution policy and when it is asked, the
limits, the lists holding an item, the Markdown and OPML exports and their escaping, the export of a member's data,
forgetting a member or an item, the events, and the contract of the stores, in memory and on SQLite, with the rows the
DBAL store locks. In the monorepo, Infection holds the package at 100 % of covered mutants.

The integration suite, under `tests/Integration`, runs the same contract on MySQL and PostgreSQL, from the URLs in
`PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL`, and is skipped without them. Two connections there show that a
second request waits for the first, then finds the bound reached or the item on the list: lists made at once, from an
owner's first, entries added and members invited at once, and the same item added twice at once.

The fuzz target `curated-list-definition`, under `tests/Fuzz`, gives the list reader any JSON: a list is read within its
bounds or refused with `InvalidCuratedList`, holds no control character it should not, keeps no white space around its
title and description, and reads back the same. The fuzz target `curated-markdown-export` gives the Markdown export any
label, address and note: an entry stays on one line, no construct escapes from its label or its note, and the only link
is the item's absolute web address. The benchmark `CuratedListsBench` measures a list of 1 000 entries read, its last
entry moved first, the lists among two hundred that hold an item, and the full list exported as Markdown and as OPML.

## Testing code that reads lists

Build `CuratedLists` on an `InMemoryCuratedListsStore` with Symfony's `MockClock`:

```php
$lists = new CuratedLists(new InMemoryCuratedListsStore(), new MockClock('2026-12-04 10:00:00'));

$list = $lists->create('ada', new ListDefinition('Best of 2026', access: Access::Closed));
$lists->add('ada', $list->id, new ItemRef('game', '1817'));

self::assertCount(1, $lists->listsContaining(null, new ItemRef('game', '1817')));
```
