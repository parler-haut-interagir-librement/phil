# Reference

## Announcing from a migration

| Type | Kind | Role |
|---|---|---|
| `AnnouncingMigration` | abstract class | A Doctrine `AbstractMigration` with `note()` and `news()` |
| `Announcing` | interface | `announceWith(Announcements)`: what the factory calls |
| `Announces` | trait | `announceWith()`, `note()` and `news()`, for a base class of an application's own |
| `News` | `final readonly class` | A title, its lines and, maybe, a URL |
| `AnnouncementsMissing` | `LogicException` | A migration announced without being given the announcements |

`note()` takes one line per locale — `['fr' => '* Nouveau calendrier.', 'en' => '* A new calendar.']` — and
`news()` one `News` per locale. A locale is a language, and maybe a region: `fr` or `fr_CA`. A note is a line of
text; a piece of news has a title, and its URL is a URL or none. Anything else is an `InvalidAnnouncement`.

An application that has a base migration of its own uses the trait:

```php
abstract class SiteMigration extends AbstractMigration implements Announcing
{
    use Announces;
}
```

## What a run announces

| Type | Kind | Role |
|---|---|---|
| `Announcements` | `final class` | The notes and news of a run, kept by the migration that left them |
| `Release` | `final readonly class` | What the run announces, in the order of the migrations; `notesIn()` and `newsIn()` by locale |
| `AnnouncingMigrationFactory` | decorates `MigrationFactory` | Gives the announcements to every `Announcing` migration |
| `AnnouncingMigrator` | decorates `Migrator` | Announces the run once it succeeds |
| `Contract\PendingAnnouncements` | `interface` | Where the announcements of a failed run wait |
| `Dbal\DbalPendingAnnouncements` | `final readonly class` | Keeps them in the database that is migrated |

The migrator clears the announcements as a run starts, then, once it is over, takes the notes and news of the
migrations that ran to the end — neither skipped nor failed:

| The run | What is announced | What waits |
|---|---|---|
| up, succeeded | what waited, then every migration that ran to the end, in the order of the versions | nothing more |
| up, failed, not all or nothing | nothing | also the migrations that ran before the failure, which stay |
| up or down, failed, all or nothing | nothing: everything was rolled back | what waited |
| down, succeeded | what the `down()` methods announce themselves | what waited, without the migrations reverted |
| down, failed, not all or nothing | nothing | what waited, without the migrations reverted before the failure |
| `--dry-run` | nothing | what waited |

## What waits after a failed run

A deployment that fails at its third migration announces nothing; tried again, it announces all of its migrations
together. Each migration is announced once: when it ran again since, what it says now replaces what it left.

`DbalPendingAnnouncements` keeps what waits in the table `phil_migration_pending`, as JSON, because each deployment may
have a directory or a container of its own. The table is created by the first failed run that leaves announcements, and
dropped as soon as nothing waits: `doctrine:schema:validate` and `doctrine:migrations:diff` see it only between the two.
Do not keep the `DROP TABLE phil_migration_pending` that `diff` would then write.

`beside()` opens a connection of its own, with the parameters and the middlewares of the one the migrations run on, whose
transaction a failed migration may leave open or miscounted. An SQLite database in memory shares the connection given. An
SQLite file has one writer at a time: when a failed migration leaves its transaction open, nothing can be kept, and the
log says so. A `wrapperClass` is not kept; an application whose wrapper chooses the database gives the constructor a
connection to the right one.

When every migration has already run, Doctrine Migrations stops before the migrator, with `--allow-no-migration` or not,
and an empty plan given to the migrator changes nothing either: what waits stays, and goes with the next run up that
executes a migration.

A failure to keep or to take what waits is logged as an error and changes nothing to the run: the error of the migration
stands, and a run that succeeded stays a success. What could not be taken is not sent, and waits for the next run. A
process killed during a run keeps nothing of that run.

A note that several migrations of the run bring is told once in each locale, where it first comes; the other notes
keep their order. Two notes are the same when they only differ by the spaces around them, so
`'* Libraries updated. '` and `'* Libraries updated.'` are told once. A note told in French and English by one
migration, and only in French by another, is told once in French and once in English. A piece of news is told once
the same way, when its title, its lines, each without the spaces around it, and its address are the same.

A region reads what is written in its language: a note in `fr` alone is told in `fr_CA`, and a note in both is told there
in its `fr_CA` words. Nothing else is read instead: not `fr_CA` for `fr`, nor `fr_FR` for `fr_CA`, nor English. Two
channels of one transport, one in `fr` and one in `fr_CA`, therefore tell the same note twice: keep one.

Announcing comes after Doctrine committed, so a migration announced is a migration kept. What waited is forgotten just
before it is sent, so that it never goes twice.

## Channels

| Type | Kind | Role |
|---|---|---|
| `Channel` | `final readonly class` | Where and how a release is announced |
| `Content` | enum | `Notes` or `News` |
| `Announcer` | `final readonly class` | Announces a release on every channel |
| `Publisher` | interface | Sends one message on a transport |
| `ChatterPublisher` | `final readonly class` | Publishes through the chatter of `symfony/notifier` |

| `Channel` argument | Default | Role |
|---|---|---|
| `transport` | | The chatter transport, as `symfony/notifier` names it |
| `locale` | | The locale the announcement is read in; a note or a piece of news not written in it is read in its language, `fr` for `fr_CA`, and left out when it is in neither |
| `content` | `Content::Notes` | The release notes, or the news |
| `title` | `''` | The title of the first message; none when empty |
| `continued` | `''` | The title of the messages that follow; none when empty |
| `heading` | `'{title}'` | The line of a piece of news that holds its title |
| `link` | `'{url}'` | The line that holds its URL; none when empty or when the news has no URL |
| `maxLength` | `2000` | The longest message, in characters: 2000 on Discord; 100 at least |

A title takes half of a message at most. `{counter}` in `title` or `continued` becomes ` (2/3)` when the release
takes more than one message, and nothing when it takes one.

A message that cannot be sent does not hold back the next ones: the rest of the channel and the other channels are still
told, and the migrations, which already ran, stay. The log gets one error per channel, with how many messages are missing,
out of how many, and why.

## How messages are cut

The lines of a channel are put together, one per line, as long as the message, title and blank line included, fits
`maxLength`; the next line starts the next message. A line too long alone is cut at its last space that fits, or in
the middle of a word when none does. The room a title takes is counted with its counter, so a release of ten
messages makes room for ` (10/10)`. Lengths are counted in characters, never in bytes.
