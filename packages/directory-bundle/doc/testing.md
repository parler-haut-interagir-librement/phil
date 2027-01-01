# Testing

| Area | What is covered |
|---|---|
| `Listing` | The genre and the author set once, the editors and their bounds, who may edit, an erased user forgotten, closed and reopened, the key and the date of an import |
| The claims, the refusals, the reports | Asked, withdrawn, accepted and refused once; what becomes of the former author; a proof kept to the day its period ends, then deleted; what a listing hidden by the moderation shows; what an export gives and an erasure takes |
| The listings by distance | The order and the bounds, a city found, unknown or failing; the Stimulus controller, under Node's test runner (`tests/js`) |
| The six pipelines | Mapping, merging and normalizing the contact, the address, the location, the related listings, what the genre adds and the editor, half a position |
| Relations | `Relations` by key and by genre, a relation named like a genre, the titles of `RelatedListings`, the shape of `related` refused when it is not lists by relation |
| `BinaryKeysListener` | `genre`, `author`, `import_key` and `edited_by` in `utf8mb4_bin` in the schema generated for MySQL and MariaDB with the mapping listener of content-bundle, the default collation on SQLite, where values that differ only by case or accent are four rows, the options a field already has kept, `editedBy` left alone when it is not mapped, another entity left as it is, and the listener run after the mapping listener in the test kernel |
| What a genre adds | `GenreData` with and without each bundle; in an application, the form, the page, the refusals, the list cut by category, the categories that follow what is published and a merge |
| The contact cards and the prices | The form without JavaScript: order, removal, errors on their field; the reserved cards never on a public page; a card exported to its person and erased from every version; exact amounts, zero refused |
| Closed listings | Who says so, the day refused when it is to come, the page, the lists, a genre that leaves them out |
| A set moment | A listing published then withdrawn by the command of `phil/scheduled-transitions-bundle`: the list, the category, the page, the related listings, the sitemap and the search, before and after; a draft changed since stays offline; an unlisted listing is not found by the search |
| The address and the contact card | Shown for a genre that asks for it, not for another; no section without any |
| Importing | The addresses, the people and the dates kept in two locales, each refusal, the same import run again, relations, bounded memory |
| Configuration and services | The tree, the defaults, the services, what is prepended and when |
| `DirectoryRoutes` | The routes of each genre, their names, methods and requirements |
| `ListingVoter`, `Actors` | Each attribute for the author, an editor, a stranger, an administrator and nobody |
| A directory in an application | Writing, editing as an editor, the draft kept, publishing, the history, an old slug redirected, the sitemap, a slug already taken, the pages of a genre, a listing without a slug left out, related listings on both sides and their checks, the listings that name one looked up among the live rows, an erased user, a privacy request that exports then erases what a user wrote, and nothing of it left in the raw rows by `AssertsRawErasure` of `phil/privacy-bundle`, a directory larger than a batch erased with the entities of the caller still managed, a listing kept out of search engines then unlisted: the sitemap, the list of its genre, the related listings, its robots directives and who may decide |

A functional suite boots a kernel with FrameworkBundle, DoctrineBundle on a SQLite file, TwigBundle, content-bundle
and the bundle, with the security services built by hand: `DirectoryBundleTest` signs in by setting a token and drives
every page through the browser kit. `GenreDataTest` and `ImportTest` use a second kernel, `GenreDataApp`, with
`phil/custom-fields-bundle`, `phil/taxonomy-bundle` and `phil/opening-hours-bundle`: the first has none of them.

```sh
vendor/bin/phpunit packages/directory-bundle/tests
```

The suite `tests/Integration` runs `BinaryKeysListener` on a real MySQL 8.4 and PostgreSQL 17: the listings of the
authors `ann`, `Ann`, `ANN` and `ánn`, in genres of the same names, and the versions they wrote, are each found by their
own author, genre and writer only, and on MySQL the four columns are in `utf8mb4_bin` and the tables of the previous
version reach it through the schema diff. `MySqlScheduledListingTest` and `PostgreSqlScheduledListingTest` run the
listing published at a set moment there; `MySqlUpgradeTest` and `PostgreSqlUpgradeTest` bring tables and listings
written by 0.4.2 to this version with the statements of [Installation](installation.md#upgrading-from-04), in a database
of their own. Each server's test reads its URL from `PHIL_TEST_MYSQL_URL` or `PHIL_TEST_POSTGRESQL_URL` and is skipped
without it:

```sh
PHIL_TEST_MYSQL_URL='mysql://phil:phil@127.0.0.1:13306/phil_test?serverVersion=8.4' \
PHIL_TEST_POSTGRESQL_URL='postgresql://phil:phil@127.0.0.1:15432/phil_test?serverVersion=17' \
vendor/bin/phpunit packages/directory-bundle/tests/Integration
```

## Benchmarks

`DirectoryBench` boots the functional application on SQLite in memory and reads the related listings and the
published listings of a genre, with 10, 100 and 500 larps. From the monorepo root:

```sh
composer bench -- packages/directory-bundle/tests/Benchmark
```
