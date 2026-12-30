# Installation

```sh
composer require phil/reviews-bundle
```

With Symfony Flex, the recipe registers the bundle, writes `config/packages/phil_reviews.yaml` with one type of
subject, and imports the pages under `/reviews`. Without it, register the bundle in `config/bundles.php`:

```php
Phil\ReviewsBundle\PhilReviewsBundle::class => ['all' => true],
```

declare at least one type of subject ([Configuration](configuration.md)), and import the pages:

```yaml
# config/routes/phil_reviews.yaml
phil_reviews:
    resource: '@PhilReviewsBundle/config/routes.php'
    prefix: /reviews
```

## The tables

The bundle keeps its reviews through Doctrine DBAL, on the connection `connection` names. With the ORM installed,
its tables are added to the schema the ORM generates for that connection, so that the migrations write them:

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

| Table | What it holds |
|---|---|
| `phil_review` | One row per review, unique by subject and author. |
| `phil_review_score` | The score of each criterion a review rated. |
| `phil_review_superlative` | The superlatives a review gave. |
| `phil_review_vote` | The votes of helpfulness, unique by review and voter. |
| `phil_review_subject` | The ratings of each subject, and whether its reviews are suspended. |

Version 0.2 adds the column `version` to `phil_review`, an integer that is 0 for the reviews already there: write and
run the migration as above before the new code serves requests.

### Collation of the keys

**Keys compare byte by byte**, as PHP compares them: the review of `ada` never stands in the way of `Ada`'s, and the
subject `game:Catan` is not `game:catan`.

| Table | Columns in `utf8mb4_bin` on MySQL and MariaDB |
|---|---|
| `phil_review` | `id`, `subject_type`, `subject_id`, `author`, `response_by` |
| `phil_review_score` | `review_id`, `criterion` |
| `phil_review_superlative` | `review_id`, `label` |
| `phil_review_vote` | `review_id`, `voter` |
| `phil_review_subject` | `subject_type`, `subject_id` |

On MySQL and MariaDB, these columns take the `utf8mb4` character set and the `utf8mb4_bin` collation: the default
collation of MySQL 8, `utf8mb4_0900_ai_ci`, folds case and accents. PostgreSQL and SQLite already compare bytes: their
columns keep the default.

`utf8mb4_bin` ignores the spaces that end a text; the bundle refuses the identifiers of members and subjects that hold
one, so that two of them never differ by final spaces only.

### Upgrading from 0.2

Until 0.3, the tables that `doctrine:migrations:diff` created on MySQL and MariaDB kept the default collation of the
connection, since the schema listener did not give the platform: the keys folded case and accents.
`doctrine:migrations:diff` now writes the migration that brings the columns above to `utf8mb4_bin`; run it with
`doctrine:migrations:migrate`. It was tried on MySQL 8.4 and MariaDB 11.8. MySQL rewrites the tables and holds the
writes meanwhile: choose a quiet moment for large ones. Values only become more distinct: every row is kept. On
PostgreSQL and SQLite the diff has nothing to write for the collation.

Without the ORM, bring each table to its new columns in a migration of the application:

```php
use Doctrine\DBAL\Schema\Schema;
use Phil\ReviewsBundle\Infrastructure\Doctrine\ReviewTables;

$manager = $connection->createSchemaManager();
$tables = ReviewTables::configure(Schema::editor()->create(), $connection->getDatabasePlatform())->getTables();

foreach ($tables as $table) {
    $name = $table->getObjectName()->getUnqualifiedName()->getValue();
    $current = $manager->introspectTableByUnquotedName($name);
    $manager->alterTable($manager->createComparator()->compareTables($current, $table));
}
```

**What the collation had already confused stays to be repaired.** After the review of `ada`, the one of `Ada` or `adà`
on the same subject was refused as a duplicate: nothing of it was kept, and they can write it from the migration on. The
vote of the second replaced the vote of the first. Two subjects whose identifiers differ by case or accents only shared
one rating: run `phil:reviews:recompute` after the migration.

## The pages

The pages need Twig, Symfony Routing and Symfony's CSRF protection, and draw the recipes `Rating`, `Button`, `Badge`,
`Input`, `Checkbox` and `Textarea` of the PHIL UX kit, installed with the Symfony UX Toolkit:

```sh
composer require symfony/twig-bundle symfony/ux-twig-component phil/ux-kit-bundle
composer require symfony/http-client
composer require --dev symfony/ux-toolkit
for recipe in rating button badge input checkbox textarea; do
    php bin/console ux:install $recipe --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
done
```

With AssetMapper, the Stimulus controller of the votes is served without a build step.

## Optional packages

| Package | What it adds |
|---|---|
| `phil/moderation-bundle` | Reports in the one queue of the moderation, and withdrawals under the published criteria. |
| `phil/privacy-bundle` | The reviews, votes and responses in the export and the erasure of a member's data. |
| `phil/structured-data` | The schema.org `AggregateRating` of a subject. |
| `phil/spam-protection-bundle` | The honeypot, the single-use token, the proof of work and the content rules of the review form. |
| `phil/rate-limit-bundle` | The limits of the forms, by the rules `rate_limit` names. |
| `symfony/security-bundle` | The current member and those who respond, from the signed-in user. |
| `symfony/console` | `phil:reviews:recompute`. |

The package needs PHP 8.5 or later, Symfony 8.2.2 or later and Doctrine DBAL 4.5 or later.
