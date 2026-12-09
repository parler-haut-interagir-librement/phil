# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network: the identifiers, the strict reading
of a list and its bounds, who sees and who changes a list, members put on a list one by one or a hundred at once, all
or none, the membership policy and when it is asked, the limits, the recipients, the lists containing a member, the
members of exclusive lists, the export, forgetting a member, the events, and the contract of the stores, in memory
and on SQLite, with the rows the DBAL store locks. In the monorepo, Infection holds the package at 100 % of covered
mutants.

The integration suite, under `tests/Integration`, runs the same contract on MySQL and PostgreSQL, from the URLs in
`PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL`, and is skipped without them. Two connections there show that a
second request waits for the first, then finds the bound reached: lists made at once, from an owner's first, and
members put on a list at once.

The fuzz target `list-definition`, under `tests/Fuzz`, gives the list reader any JSON: a list is read within its bounds
or refused with `InvalidUserList`, holds no control character it should not, keeps no white space around its title and
description, and reads back the same. The benchmark `UserListsBench` measures a list of 5 000 members read, a hundred
members put on a new list at once, the lists a member is on among a hundred, and the members of fifty exclusive lists
gathered.

## Testing code that reads lists

Build `UserLists` on an `InMemoryUserListsStore` with Symfony's `MockClock`:

```php
$lists = new UserLists(new InMemoryUserListsStore(), new MockClock('2026-12-04 10:00:00'));

$list = $lists->create('ada', new ListDefinition('Friday table'));
$lists->add('ada', $list->id, 'bob');

self::assertSame(['bob'], $lists->recipientsOf('ada', $list->id));
```
