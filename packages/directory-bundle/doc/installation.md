# Installation

| Requirement | Version | Why |
|---|---|---|
| PHP | 8.5 or later | The floor the bundle declares |
| `phil/content-bundle` | ^0.1@dev | Listings are contents: versions, workflow, routes |
| `phil/contact-bundle`, `phil/address-bundle`, `phil/geo-bundle` | ^0.2.4@dev, ^0.2.5@dev, ^0.3.1@dev | The contact card, the address and the position of a listing, their columns and form types |
| `phil/ddd-bundle` | ^0.1@dev | The identifier of a listing and its Doctrine type |
| `phil/sitemap` | ^0.1@dev | The sitemap provider, collected when `phil/sitemap-bundle` is installed |
| `phil/indexing-consent` | ^0.1@dev | Who finds a listing, as its author decides |
| `doctrine/orm`, `doctrine/dbal` | ^3.7, ^4.5 | The three tables; the platform of the connection, which `BinaryKeysListener` reads |
| `symfony/form`, `symfony/routing`, `symfony/http-kernel` | ^8.2 | The forms, the routes and the controller |
| `symfony/translation-contracts` | ^3.8 | The errors the forms add, in the reader's language |
| `symfony/security-core` | ^8.2 | Who is signed in, and the voter |
| `symfony/console` | ^8.2 | The command that deletes the old proofs of the claims ([Claims](claims-and-reports.md#what-a-claim-keeps)) |
| `symfony/workflow`, `psr/clock`, `psr/event-dispatcher` | ^8.2.2, ^1.0, ^1.0 | The publication the categories follow; the date of a new listing; the events an application listens to |
| `phil/custom-fields-bundle`, `phil/taxonomy-bundle`, `phil/opening-hours-bundle` | optional: ^0.2, ^0.2.2, ^0.2.2 | What a genre adds: fields, categories, opening hours ([Configuration](configuration.md#what-a-genre-adds)) |
| `phil/money-bundle` | optional: ^0.2.3 | The prices of a genre ([Listings](listings.md#prices)) |
| `phil/scheduled-transitions-bundle` | optional: ^0.3 | Listings published and withdrawn at a set moment ([Listings](listings.md#publishing-and-withdrawing-at-a-set-moment)) |
| `phil/moderation-bundle` | optional: ^0.6 | Listings reported as out of date ([Reports](claims-and-reports.md#reports)) |
| `phil/search-bundle` | optional: ^0.6 | The search of the site, which leaves the unlisted listings out |
| `twig/twig` | ^3.21 | The pages |

```sh
composer require phil/directory-bundle
```

```php
// config/bundles.php
return [
    // ...
    Phil\ContentBundle\PhilContentBundle::class => ['all' => true],
    Phil\ContactBundle\PhilContactBundle::class => ['all' => true],
    Phil\AddressBundle\PhilAddressBundle::class => ['all' => true],
    Phil\GeoBundle\PhilGeoBundle::class => ['all' => true],
    Phil\DirectoryBundle\PhilDirectoryBundle::class => ['all' => true],
];
```

## What the bundle prepends

When the extension is registered, the bundle prepends:

- to `doctrine`: the attribute mapping `PhilDirectory` of `src/Domain/Model`;
- to `phil_content`: `Listing` as a content root, under the resource key `listing`.

The identifier `ListingId` has the `IdentifierType` of `phil/ddd-bundle`, registered under the name of its class: the
bundle tags it and runs the pass that registers it, and the `id` column of a listing names no type.

The application creates the tables with its own migrations. The listing's table holds who finds it in two columns,
`indexing` (`listed` by default) and `site_listed` (true by default), so that a migration adds them to existing rows
without changing what they show.

### Collation of the keys

**The genre, the author and who wrote a version compare byte by byte**, as PHP compares them. A user identifier may
mix cases: a query on `author` for `Ann` — an application's list of a user's listings — never returns those of `ann`,
and erasing `Ann` never empties `edited_by` on the versions `ann` wrote. The bundle writes
genres in lowercase ASCII; a row written outside it in the genre `Podcast` or `pódcast` is never listed under
`podcast`. `BinaryKeysListener` gives these columns the binary collation when the ORM loads the metadata of `Listing`,
and of every class that implements `EditedByCapable`, on MySQL or MariaDB; the mapping itself stays the same on every
platform. `edited_by` is mapped by the mapping listener of content-bundle on the same event: the bundle registers
`BinaryKeysListener` after it, with a lower priority.
The keys of the rows of a listing — locale and stage — are those of content-bundle, which gives them the same
collation.

| Table | Columns in `utf8mb4_bin` on MySQL and MariaDB |
|---|---|
| `phil_directory_listing` | `genre`, `author`, `import_key` |
| `phil_directory_listing_dimension` | `edited_by` |
| `phil_directory_claim` | `claimant` |

On MySQL and MariaDB, these columns take the `utf8mb4` character set and the `utf8mb4_bin` collation, given the
connection's platform: the default collation of MySQL 8, `utf8mb4_0900_ai_ci`, folds case and accents. PostgreSQL's
default collations are deterministic, equal only when the bytes are, and SQLite compares bytes: their columns keep the
default.

#### Upgrading from 0.1

The tables of a 0.1 install on MySQL or MariaDB kept the connection's collation. `doctrine:migrations:diff` writes the
migration that brings `genre`, `author` and `edited_by` to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`.
By hand, per platform:

```sql
-- MySQL and MariaDB
ALTER TABLE phil_directory_listing
    MODIFY genre VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
    MODIFY author VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL;
ALTER TABLE phil_directory_listing_dimension
    MODIFY edited_by VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL;
-- PostgreSQL: nothing to run, the default collation is deterministic.
-- SQLite: nothing to run, the columns compare bytes.
```

The change only makes values more distinct; none of these columns is part of a unique key. It parts what the case-insensitive
collation joined: a genre or an author that a lookup in another case found stops matching from the migration on.
Before migrating, list the authors and the writers of versions written in more than one case:

```sql
SELECT author, COUNT(*) AS row_count FROM phil_directory_listing
GROUP BY author HAVING COUNT(DISTINCT CAST(author AS BINARY)) > 1;
SELECT edited_by, COUNT(*) AS row_count FROM phil_directory_listing_dimension
GROUP BY edited_by HAVING COUNT(DISTINCT CAST(edited_by AS BINARY)) > 1;
```

Each line is one user under several spellings. Keep them apart when they are two users, or bring the rows to the
spelling of the user identifier with an `UPDATE` before the migration.

#### Upgrading from 0.4

Version 0.5 adds six columns to the table of the listings and seven to the table of their rows, and creates the table of
the claims, which stays empty until a genre turns [`claims`](claims-and-reports.md#claims) on. No row is rewritten.
After `composer update`, with a backup of the database:

```sh
bin/console doctrine:migrations:diff      # writes the migration: read it
bin/console doctrine:migrations:migrate
bin/console cache:clear
```

Migrate before the new code answers visitors: it reads the new columns. The migration also holds what the new version of
`phil/content-bundle` changes. By hand, per platform:

```sql
-- MySQL and MariaDB
ALTER TABLE phil_directory_listing
    ADD closed TINYINT DEFAULT 0 NOT NULL,
    ADD closed_on DATE DEFAULT NULL,
    ADD created_at DATETIME DEFAULT NULL,
    ADD import_key VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
    ADD hidden TINYINT DEFAULT 0 NOT NULL,
    ADD confirmed_at DATETIME DEFAULT NULL;
CREATE UNIQUE INDEX phil_directory_listing_import ON phil_directory_listing (import_key);
ALTER TABLE phil_directory_listing_dimension
    ADD fields JSON DEFAULT NULL,
    ADD categories JSON DEFAULT NULL,
    ADD opening_hours JSON DEFAULT NULL,
    ADD contacts JSON DEFAULT NULL,
    ADD prices JSON DEFAULT NULL,
    ADD refusal_reason LONGTEXT DEFAULT NULL,
    ADD refused_at DATETIME DEFAULT NULL;
CREATE TABLE phil_directory_claim (
    id BINARY(16) NOT NULL,
    listing_id BINARY(16) NOT NULL,
    claimant VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    status VARCHAR(16) NOT NULL,
    waiting TINYINT DEFAULT NULL,
    proof LONGTEXT DEFAULT NULL,
    reason LONGTEXT DEFAULT NULL,
    asked_at DATETIME NOT NULL,
    decided_at DATETIME DEFAULT NULL,
    PRIMARY KEY (id)
);
CREATE UNIQUE INDEX phil_directory_claim_person ON phil_directory_claim (listing_id, claimant, waiting);
CREATE INDEX phil_directory_claim_claimant ON phil_directory_claim (claimant);
CREATE INDEX phil_directory_claim_waiting ON phil_directory_claim (status, asked_at);
CREATE INDEX phil_directory_claim_decided ON phil_directory_claim (decided_at);

-- PostgreSQL
ALTER TABLE phil_directory_listing
    ADD closed BOOLEAN DEFAULT false NOT NULL,
    ADD closed_on DATE DEFAULT NULL,
    ADD created_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
    ADD import_key VARCHAR(255) DEFAULT NULL,
    ADD hidden BOOLEAN DEFAULT false NOT NULL,
    ADD confirmed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL;
CREATE UNIQUE INDEX phil_directory_listing_import ON phil_directory_listing (import_key);
ALTER TABLE phil_directory_listing_dimension
    ADD fields JSON DEFAULT NULL,
    ADD categories JSON DEFAULT NULL,
    ADD opening_hours JSON DEFAULT NULL,
    ADD contacts JSON DEFAULT NULL,
    ADD prices JSON DEFAULT NULL,
    ADD refusal_reason TEXT DEFAULT NULL,
    ADD refused_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL;
CREATE TABLE phil_directory_claim (
    id UUID NOT NULL,
    listing_id UUID NOT NULL,
    claimant VARCHAR(255) NOT NULL,
    status VARCHAR(16) NOT NULL,
    waiting BOOLEAN DEFAULT NULL,
    proof TEXT DEFAULT NULL,
    reason TEXT DEFAULT NULL,
    asked_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
    decided_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
    PRIMARY KEY (id)
);
CREATE UNIQUE INDEX phil_directory_claim_person ON phil_directory_claim (listing_id, claimant, waiting);
CREATE INDEX phil_directory_claim_claimant ON phil_directory_claim (claimant);
CREATE INDEX phil_directory_claim_waiting ON phil_directory_claim (status, asked_at);
CREATE INDEX phil_directory_claim_decided ON phil_directory_claim (decided_at);

-- SQLite
ALTER TABLE phil_directory_listing ADD COLUMN closed BOOLEAN DEFAULT 0 NOT NULL;
ALTER TABLE phil_directory_listing ADD COLUMN closed_on DATE DEFAULT NULL;
ALTER TABLE phil_directory_listing ADD COLUMN created_at DATETIME DEFAULT NULL;
ALTER TABLE phil_directory_listing ADD COLUMN import_key VARCHAR(255) DEFAULT NULL;
CREATE UNIQUE INDEX phil_directory_listing_import ON phil_directory_listing (import_key);
ALTER TABLE phil_directory_listing_dimension ADD COLUMN fields CLOB DEFAULT NULL;
ALTER TABLE phil_directory_listing_dimension ADD COLUMN categories CLOB DEFAULT NULL;
ALTER TABLE phil_directory_listing_dimension ADD COLUMN opening_hours CLOB DEFAULT NULL;
ALTER TABLE phil_directory_listing_dimension ADD COLUMN contacts CLOB DEFAULT NULL;
ALTER TABLE phil_directory_listing_dimension ADD COLUMN prices CLOB DEFAULT NULL;
ALTER TABLE phil_directory_listing ADD COLUMN hidden BOOLEAN DEFAULT 0 NOT NULL;
ALTER TABLE phil_directory_listing ADD COLUMN confirmed_at DATETIME DEFAULT NULL;
ALTER TABLE phil_directory_listing_dimension ADD COLUMN refusal_reason CLOB DEFAULT NULL;
ALTER TABLE phil_directory_listing_dimension ADD COLUMN refused_at DATETIME DEFAULT NULL;
CREATE TABLE phil_directory_claim (id BLOB NOT NULL, listing_id BLOB NOT NULL, claimant VARCHAR(255) NOT NULL, status VARCHAR(16) NOT NULL, waiting BOOLEAN DEFAULT NULL, proof CLOB DEFAULT NULL, reason CLOB DEFAULT NULL, asked_at DATETIME NOT NULL, decided_at DATETIME DEFAULT NULL, PRIMARY KEY (id));
CREATE UNIQUE INDEX phil_directory_claim_person ON phil_directory_claim (listing_id, claimant, waiting);
CREATE INDEX phil_directory_claim_claimant ON phil_directory_claim (claimant);
CREATE INDEX phil_directory_claim_waiting ON phil_directory_claim (status, asked_at);
CREATE INDEX phil_directory_claim_decided ON phil_directory_claim (decided_at);
```

Existing listings are open, keep who finds them, and what the site shows does not change. Only a listing written after
the upgrade is unlisted, unless its genre has [`listed: true`](configuration.md#what-a-genre-adds). Their `created_at`
stays empty: nothing says when they were written.

The page of a listing still shows neither its address nor how to reach it: a genre shows them with
[`contact_details`](configuration.md#what-a-genre-adds). An application that overrides `show.html.twig` or
`form.html.twig` compares its own with the new ones.

## Security

The bundle reads the services `security.token_storage` and `security.authorization_checker`, which SecurityBundle
provides. The user is the identifier of the token — `getUserIdentifier()` — and an administrator is a user granted the
role `admin_role`, through the role hierarchy when there is one. Nobody signed in reads the published listings and
nothing else.
