# The server store

With `server.enabled`, a signed-in user's drafts are also kept on the server, so that they follow the user to another
device. A visitor's drafts stay in their browser.

## Users

`DraftOwner` names the user: by default `DataSubjectDraftOwner`, the person `phil/privacy-bundle` answers requests about,
when that bundle is installed; otherwise `TokenDraftOwner`, the user identifier of Symfony Security. The table keeps
only a keyed hash of it, 64 hexadecimal digits, under a key derived from the secret by HKDF-SHA256 under
`phil_forms_autosave.draft_key`, and every read or write is made under the hash of the current user, so
a user never reaches another's draft, even with its key.

A draft kept under a secret of [`previous_secrets`](configuration.md#changing-the-secret) is found too, and its next save
keeps it under the current one.

## Access and erasure requests

With `phil/privacy-bundle` 0.6.4 or later installed, the drafts of a person are in the answer to their requests, as the
module `forms_autosave`. The export gives `drafts`, each with `saved_at`, `delete_after` and `fields`; one that no longer
opens has `unreadable` instead of its fields, and is not deleted by the export. The erasure deletes them all. The drafts
in the person's own browsers are out of the server's reach.

The identifier of the request must be the one `DraftOwner` gives. That is so by default, the user class implementing
`DataSubjectUser`; a `server.owner` of your own gives the same identifier as your `CurrentDataSubject`.

## Revisions and conflicts

Each save names the revision it replaces, null for a first save. The first revision of a draft is a random number, so that
a tab still open on a draft discarded, sent or expired since does not hold the revision of the next one. The server keeps the draft by compare-and-set: an
insertion fails if the draft exists, a replacement if another revision was saved meanwhile. Either way the endpoint
answers `409` with the revision kept, and the controller reads the server's draft and shows the notice of a newer
draft: the user uses it, or keeps the values in the form, which then replace it. A draft of another version of the form
can only be replaced; one gone since is replaced at once; one that cannot be read is told as a
[failure](javascript.md#the-status).

## Encryption

Each draft is sealed by `DraftSealer` in a context naming its owner's hash and its key, so that a sealed draft copied
to another row does not open. With `server.encrypt` on, `KeyManagementSealer` seals by the envelope encryption of
Symfony's KeyManagement component: a fresh data key per draft wrapped by the master key `server.key` names, the
content encrypted locally with AES-256-GCM, the context authenticated with it. The sealed draft is stored in base64:
a byte of format, `3`, a byte of algorithm, `1` for this envelope encryption, both authenticated ahead of the context
so that a later algorithm comes as a new byte no reader mistakes for this one, then the envelope. A draft sealed before
0.4.0-alpha, the envelope alone, still opens. The envelope names its master key, so drafts sealed before `server.key` changed still open while the KMS holds the old
key. A draft that no longer opens — altered, moved, under a master key the KMS no longer holds, or while the KMS
cannot be reached — is deleted when read, unless another revision was saved meanwhile. With `server.encrypt: false`,
`PlainSealer` stores what users typed in clear.

## Expiry

A draft is kept `ttl` seconds after its last save. An expired draft is read as none, and a save over it starts a new
one. The expired draft is removed only while it is still the one read, by its revision and its expiry: of two saves
that meet on it, the second answers `409` instead of deleting the first. `phil:forms-autosave:purge` deletes the
expired drafts:

```sh
bin/console phil:forms-autosave:purge
```

## The table

`phil_form_draft`: `owner` and `draft_key`, the primary key; `revision`; `payload`, the sealed content; `saved_at` and
`expires_at`, in UTC, the latter indexed for the purge. It is mapped for Doctrine when the server store is on; the
store writes it by plain queries on its connection, which leave the entity manager open when a race is lost.

### Collation of the key

**The key compares byte by byte**, as PHP compares it. A draft key mixes cases — `DraftKey` takes letters of both
cases —, so the draft `AbcdefghijklmnoP` and the draft `abcdefghijklmnop` are two drafts: neither is read, replaced or
deleted for the other, and saving one never fails on the other's primary key. The owners' hashes are lowercase
hexadecimal, which compares the same under any collation; they take the binary collation all the same, so that the
key of the table never depends on the server.

With the Doctrine store, `BinaryKeysListener` gives `owner` and `draft_key` the binary collation when the ORM loads the
metadata of `Draft` on MySQL or MariaDB; the mapping itself stays the same on every platform. On MySQL and MariaDB,
these columns take the `utf8mb4` character set and the `utf8mb4_bin` collation, given the connection's platform: the
default collation of MySQL 8, `utf8mb4_0900_ai_ci`, folds case and accents. PostgreSQL's default collations are
deterministic, equal only when the bytes are, and SQLite compares bytes: their columns keep the default.

#### Upgrading from 0.2

The table of a 0.2 install on MySQL or MariaDB kept the connection's collation. `doctrine:migrations:diff` writes the
migration that brings `owner` and `draft_key` to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`. By hand,
per platform:

```sql
-- MySQL and MariaDB
ALTER TABLE phil_form_draft
    MODIFY owner VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    MODIFY draft_key VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL;
-- PostgreSQL: nothing to run, the default collation is deterministic.
-- SQLite: nothing to run, the columns compare bytes.
```

The change only makes values more distinct, so no existing row breaks the primary key. Under the old collation, two
drafts whose keys differed only by case could not both be kept: the second save was answered `409`, and read the
first. From the migration on, each is saved under its own key.
