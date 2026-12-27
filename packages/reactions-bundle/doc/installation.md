# Installation

## Requirements

PHP 8.5 or later with `ext-intl`, Symfony 8.2.2 or later, Symfony UX Live Component 3.9.1 and Twig Component 3.8 or
later, Doctrine DBAL 4.5 and ORM 3.7, and twig/intl-extra, whose `format_list` writes the names of those who reacted in
the language of the page. The bundle registers the extension of twig/intl-extra itself, unless TwigExtraBundle is there
to register it. FrameworkBundle's CSRF protection has to be on: the container stops with a message that says so
otherwise. The token is stateless and needs no session.

## The Flex recipe

The Flex recipe of the bundle registers it in `config/bundles.php`, writes `config/packages/phil_reactions.yaml`, which
names `App\Reactions\CurrentMember` as the member, copies that class to `src/Reactions/CurrentMember.php`, and writes
the route of the plain form in `config/routes/phil_reactions.yaml`. Until the application makes the class read the
signed-in account, it gives nobody: every visitor sees what is counted, and the application boots with Symfony
Security too. The recipe lives in the recipes repository of PHIL, read once the application lists that repository in
`extra.symfony.endpoint`; without it, register the bundle and write the configuration by hand, as below.

## The bundle

```php
// config/bundles.php
Phil\UxKitBundle\PhilUxKitBundle::class => ['all' => true],
Phil\ReactionsBundle\PhilReactionsBundle::class => ['all' => true],
```

## The table

The bundle maps the table `phil_reaction` for Doctrine: generate a migration, or let the schema tools create it. The
moment of a reaction, `reacted_at`, is a `datetime_utc_immutable` column: written and read back in UTC, whatever the
time zone of the server or of the connection.

```sh
php bin/console doctrine:migrations:diff
```

### Collation of the keys

**Keys compare byte by byte**, as PHP compares them: the reactions of `Ann` are never those of `ann`, nor the counters
of the content `page:A` those of `page:a`. `BinaryKeysListener` gives these fields the binary collation when the ORM
loads their metadata on MySQL or MariaDB; the mapping itself stays the same on every platform.

| Table | Columns in `utf8mb4_bin` on MySQL and MariaDB |
|---|---|
| `phil_reaction` | `content`, `member_id` |

On MySQL and MariaDB, these columns take the `utf8mb4` character set and the `utf8mb4_bin` collation: the default
collation of MySQL 8, `utf8mb4_0900_ai_ci`, folds case and accents. PostgreSQL and SQLite already compare bytes: their
columns keep the default.

### Upgrading from 0.3

Until 0.4, these columns kept the default collation of the connection on MySQL and MariaDB. `doctrine:migrations:diff`
writes the migration that brings them to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`. It was tried on MySQL
8.4 and MariaDB 11.8. The server rewrites the table and holds the writes meanwhile: choose a quiet moment for a large
one. Every row is kept. On PostgreSQL and SQLite the diff has nothing to write.

**What the collation had already confused stays to be repaired.** When `ann` reacted after `Ann`, nothing was written
for them, and withdrawing that reaction removed the one of `Ann`: they react again. The counters are read from the rows,
and are right after the migration. An erasure made for one of the two members before it also deleted the reactions of
the other, which cannot be brought back from the table.

`utf8mb4_bin` ignores the spaces that end a text. The bundle compares the members with their length, so that `ann`
followed by a space never reads, exports nor erases what is of `ann`; the table holds one reaction for the two, with
each code on each content, and saving the second throws `AlreadyReacted`. If the table already holds both, the migration
stops on `Duplicate entry` without losing a row; find them before it, delete those with the spaces, then run it again:

```sql
SELECT RTRIM(content), RTRIM(member_id), code FROM phil_reaction
GROUP BY BINARY RTRIM(content), RTRIM(content), BINARY RTRIM(member_id), RTRIM(member_id), code HAVING COUNT(*) > 1;
```

## The routes

The plain form posts to one route, which the component needs to write its address:

```yaml
# config/routes/phil_reactions.yaml
phil_reactions:
    resource: '@PhilReactionsBundle/config/routes.php'
    prefix: /_reactions
```

## The recipes

The templates of the bundle draw the buttons with two recipes of the kit, installed in the application by the Symfony
UX Toolkit and nothing rendered from `vendor/`:

```sh
php bin/console ux:install reaction-button --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install reaction-picker --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
```

The components are found under the components subdirectory of the `ux_toolkit` configuration. In an environment where
the Toolkit is not enabled, as production often is, repeat it in the option `phil_ux_kit.components.subdirectory`.

The kit, whose bundle is registered beside this one, warns of a recipe that is missing when the container is built.

## The Stimulus controllers and the stylesheet

With AssetMapperBundle registered, the bundle adds its controllers and its stylesheet to the paths of the
`asset_mapper` extension. Symfony Flex enables the controllers `reactions` and `picker` of `@phil/reactions-bundle` in
`assets/controllers.json` from the bundle's `package.json`, fetched lazily: StimulusBundle loads each the first time an
element names it. Import the stylesheet:

```js
import 'phil-reactions/reactions.css';
```

Without any of this the reactions still work, through their plain forms.

## The member

The site names the service that gives the stable identifier of a member, never an email address:

```yaml
# config/packages/phil_reactions.yaml
phil_reactions:
    current_member: App\Reactions\AccountMember
```

With Symfony Security, the container is not built until `current_member` is set; `TokenCurrentMember` serves a site
whose user identifiers are stable. An identifier containing `@` is refused: see [reactions](reactions.md#the-member).

## The voter

Every reaction is refused until a voter answers the attribute `phil_reactions.react`: see
[reactions](reactions.md#who-may-react). Without Symfony Security, name a `ReactionAccess` and a `CurrentMember`.
