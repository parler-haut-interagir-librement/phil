# Upgrade

[Français](UPGRADE.fr.md)

What an application does when it moves from one minor version of `phil/webmention-bundle` to the next. The
[changelog](CHANGELOG.md) lists every change.

## From 0.2 to 0.3

The table does not change.

### Four methods of a store of the application

A `Domain\Contract\MentionStore` of the application, so that a verification never undoes a decision or an erasure:

- writes `change(string $id, callable $change): ?Mention`: read the row again under a lock, apply the change, update it,
  and never insert; answer null when the row is gone;
- writes `after(?string $id, int $limit): list<Mention>`: every mention by identifier, those after the one given;
- answers, from `remove(string $id): ?Mention`, the mention it erased, read under the same lock, or null;
- in `admit()`, makes due the mention as it holds it, not the one given, and answers `true` when it is due already. One
  it does not have is added by `Mention::received()`, with the identifier, the addresses and the date of the one given.

`Verifier::verify()` answers the mention given, unchanged, when the store does not have it: save it first.

## From 0.1 to 0.2

### Two columns

With `store: doctrine`, the table `phil_webmention_mentions` gains `attempts` (a small integer, 0 by default) and
`attempted_at` (a date, null by default). Generate the migration and run it before the new code verifies a mention:

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

The rows already there need nothing: a mention due starts without an attempt.

### A store of the application

`Domain\Contract\MentionStore` has one more method, `attempt(string $id, DateTimeImmutable $now, DateTimeImmutable
$expired): int`, called before the source of a mention is read. The store, in one operation:

- answers 0 and writes nothing when the last attempt started after `$expired`: another process is verifying it;
- else adds one to the attempts, keeps `$now` as the last one, and answers the count;
- answers 1 for a mention it does not have.

`save()` forgets the attempts of a mention that is no longer due, and `due()` gives the mentions by their last attempt,
or by their reception when they have none.

### A page that is not read

`SourcePage::of()` throws `UnreadablePage` for a page too costly to read. `Verifier` takes it as a source that does not
answer; an application that calls `SourcePage` itself catches it.
