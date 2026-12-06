# Installation

```sh
composer require phil/forum-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\ForumBundle\PhilForumBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with mbstring, Symfony 8.2 or later and Doctrine ORM 3.8 or later. It installs
`phil/ranking`, `phil/url`, `symfony/clock`, `symfony/config`, `symfony/dependency-injection` and `symfony/uid`.

## Optional packages

Each part is wired when the configuration names it or its package is installed, and left out otherwise:

| Package | What it brings | Configuration |
|---|---|---|
| `phil/trust-levels` | The new accounts are the members whose level does not open a privilege | `newcomers.trust_levels` |
| `phil/user-blocks` | A member who blocks another takes no reply from them | `user_blocks` |
| `phil/moderation-bundle` | Reports on threads and replies go to its queue; its decisions hide, show or delete them | `moderation: true` |
| `symfony/console` | The command `phil:forum:maintain` | none: installed is enough |

A forgotten package fails the container build with the `composer require` line to run.

## The tables

With the default `doctrine` store, the bundle maps its entities on the entity manager named by `entity_manager`
(`default`), from attributes, in five tables:

| Table | What it holds |
|---|---|
| `phil_forum_forum` | The forums: key, parent, title, description, tags offered, slow mode, archiving delay |
| `phil_forum_thread` | The threads: forum, author, title, link, text, tags, counts, Hot key, states, timer, merge target |
| `phil_forum_post` | The replies: thread, author, text, the post answered, visibility, votes |
| `phil_forum_vote` | One row per member and voted thread or reply |
| `phil_forum_read_mark` | One row per member and thread read |

Generate the migration as for the application's own entities:

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Every instant is mapped as `datetime_utc_immutable`, and the queries that compare instants pass the same type: a web
server, a console command and a Messenger worker running in different time zones read the same instant. The SQL type is
the one of `datetime_immutable`. An instant read back is in UTC; display it in the reader's time zone, as Twig's `date`
filter does.

## The maintenance

Timers, archiving after inactivity and the refresh of the Hot keys happen when the maintenance runs. Run it every few
minutes, from a cron line or a schedule of the application:

```sh
bin/console phil:forum:maintain
```

Each part handles 500 threads per run by default, at most 1,000 with `--limit`; [Using the forums](forums.md#maintenance)
describes each part.
