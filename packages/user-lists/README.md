# phil/user-lists

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/user-lists/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/user-lists)

**Lists of members a member keeps: players to invite, friends whose posts to read apart, a group to write to; private
unless shared, and never told to the members listed.**

phil/user-lists keeps, for each member, up to a hundred **lists** of other members, each with a title, a description
and up to 5 000 members. A list is **private** by default: its owner alone sees it and its members. The owner may
**share** it: anyone who has its address sees it then, signed in or not, and it shows on the owner's profile. The owner
alone changes a list, shared or not. A member put on a list is never told, and nothing in the library is meant to tell
them.

A feature reads a list three ways:

- **its members**, the sources of a feed composed from them (`members()`), with the owner's choice of replies — to
  anyone the owner follows, within the list, or none — and whether the list is **exclusive**: the members of an
  exclusive list leave the owner's home feed and are read in the list instead (`exclusiveMembersOf()`);
- **the recipients** an owner names by their list for an invitation or a group conversation (`recipientsOf()`);
- **the lists a member is on**, the boxes ticked beside a name (`listsContaining()`).

The application decides who may be put on a list through one interface, asked before each addition: anyone by default;
follows only, as some networks do; nobody who blocked the owner. A refusal names no reason.

It is a plain PHP library on `psr/clock`, `psr/event-dispatcher` and `symfony/uid`. The lists live in a store behind
one interface: in memory for tests and scripts, or in three tables through Doctrine DBAL, where two requests at once
never pass a bound. It holds no state between calls and runs in a worker. The pages and the feeds themselves belong to
the application or to a bundle.

## Status

| Part | State |
|---|---|
| Lists of a member: title, description, private or shared, exclusive, replies shown; a hundred per member | Implemented and tested |
| Members put on a list one by one or a hundred at once, all or none, 5 000 per list; taken off | Implemented and tested |
| A private list hidden from everyone but its owner, read the same as no list | Implemented and tested |
| Membership policy asked before each addition, refusals without a reason | Implemented and tested |
| Members of a list, recipients of an invitation, lists containing a member, members of exclusive lists | Implemented and tested |
| A list read strictly from an array, with a fuzz target | Implemented and tested |
| Events with identifiers only; the export of a member's data; forgetting a member | Implemented and tested |
| In-memory store | Implemented and tested |
| Doctrine DBAL store, its schema, the bounds held under concurrent requests (SQLite, MySQL, PostgreSQL) | Implemented and tested |
| A Symfony bundle: pages, the composed feed, the erasure of an account | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, building the service. |
| [Lists](doc/lists.md) | What a list holds, who sees it, who changes it, its bounds, and the format a form or an API gives. |
| [Integrating a feature](doc/integrating.md) | Composing a feed, naming recipients, ticking boxes, the membership policy, exporting and forgetting. |
| [Storage](doc/storage.md) | The stores in memory and on Doctrine DBAL, their tables, and the bounds under concurrent requests. |
| [Extension points](doc/extension-points.md) | The ports, events and arguments an application chooses or replaces. |
| [Testing](doc/testing.md) | The package's tests, fuzz target and benchmark, and how to test code that reads lists. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/user-lists
```

```php
use Phil\UserLists\InMemoryUserListsStore;
use Phil\UserLists\ListDefinition;
use Phil\UserLists\UserLists;
use Symfony\Component\Clock\NativeClock;

$lists = new UserLists(new InMemoryUserListsStore(), new NativeClock());

$friday = $lists->create('member-7', ListDefinition::fromArray([
    'title' => 'Friday table',
    'visibility' => 'shared',
]));
$lists->addMany('member-7', $friday->id, ['member-12', 'member-31']);

$lists->members(null, $friday->id);              // ['member-12', 'member-31']: a shared list
$lists->recipientsOf('member-7', $friday->id);   // the same, for an invitation
$lists->listsContaining('member-7', 'member-12'); // [$friday]
```

## Requirements

PHP 8.5 or later with `ext-mbstring`; `doctrine/dbal` 4.6 or later for the database store.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
