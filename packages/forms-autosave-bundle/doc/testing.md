# Testing

## The bundle's tests

`tests/Unit` covers the keys, contents and drafts, `DraftKeys`, `Drafts` — saves by revision, conflicts and races,
expiry, drafts that no longer open, the size bound, discarding and purging, drafts kept
under a replaced secret, every draft of a user given and deleted —, the same contract on both stores (the
Doctrine one on SQLite in memory, its table created from the mapping, and rows that are no draft), the KeyManagement
sealer over the component's local KMS, the owner of Symfony Security, the form type extension — the tag's values, keys
by subject and user, the fields marked, invalid submissions, the endpoint's URL, submitted forms kept until the response
—, the structure version, the labels, the cookie of sent forms, every answer of the endpoints and the CSRF tokens they
accept and refuse, the purge command, the answers to access and erasure requests, `BinaryKeysListener` — the primary key in `utf8mb4_bin` in the schema generated
for MySQL and MariaDB, the default collation on SQLite, where keys that differ only by case or accent are four drafts,
the options a field already has kept —, and the bundle's configuration, services, prepended settings and compiler pass.

`tests/Integration` runs `BinaryKeysListener` on a real MySQL 8.4 and PostgreSQL 17: drafts whose keys differ only by
case are saved, read and deleted apart by `DoctrineDraftStore`, the same key saved twice is still refused, a key that
differs by an accent is another row, and on MySQL the primary key is in `utf8mb4_bin` and the table of the previous
version reaches it through the schema diff. Each server's test reads its URL from `PHIL_TEST_MYSQL_URL` or
`PHIL_TEST_POSTGRESQL_URL` and is skipped without it.

`tests/Functional` boots a kernel with FrameworkBundle in French, DoctrineBundle on SQLite, TwigBundle,
KeyManagementBundle with a local `sodium://` client and the bundle with its server store, and plays a form from its page
to its submission: the tag and the status template, drafts saved sealed, read, refused across users and without a token,
an invalid submission and an error that keep the draft, a valid one that keeps the revision of another tab, and one that
sets the cookie and deletes the server's copy.

`tests/js` runs the controller and its modules under Node's test runner, on a small stand-in for the DOM: the fields
kept and left out, values read and written back, editors mounted again, storage refused or full, drafts expired or of
another version, the cookie of sent forms, debouncing, CSRF tokens, the server client, the status and notice, and the
controller's saves, restores, discards, conflicts and pushes to the server.

`tests/Fuzz/draft.php` fuzzes the reader of stored drafts: whatever it reads back writes the same JSON, or is refused
with `InvalidDraft`.

From the monorepo root, then from the bundle:

```sh
vendor/bin/phpunit packages/forms-autosave-bundle/tests
PHIL_TEST_MYSQL_URL='mysql://phil:phil@127.0.0.1:13306/phil_test?serverVersion=8.4' \
PHIL_TEST_POSTGRESQL_URL='postgresql://phil:phil@127.0.0.1:15432/phil_test?serverVersion=17' \
vendor/bin/phpunit packages/forms-autosave-bundle/tests/Integration
composer fuzz -- draft
node --import ./tests/js/register.mjs --test tests/js     # from packages/forms-autosave-bundle
```

Infection holds the changed code to 100 % of mutants killed.

## Testing an application

Set `server.store: memory` and `server.encrypt: false` in the `test` environment: drafts live in the process and are
emptied between requests. `Drafts` is public in the container, to seed or read drafts from a test.
