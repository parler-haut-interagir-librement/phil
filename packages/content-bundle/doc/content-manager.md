# Writing content from PHP and from migrations

`Phil\ContentBundle\Application\ContentManager` is the PHP interface of the bundle: what the console commands
call, and what an application or a Doctrine migration calls to write content. It is a service, autowired by its
class.

```php
use Phil\ContentBundle\Application\ContentManager;

final readonly class OpenTheSite
{
    public function __construct(private ContentManager $contents)
    {
    }

    public function __invoke(): void
    {
        $news = $this->contents->create('news', 'fr', [
            'templateKey' => 'news',
            'slug' => 'opening',
            'excerptTitle' => 'Opening',
            'bodySource' => 'The site **opens** today.',
        ]);
        $this->contents->publish($news, 'fr');
        $this->contents->edit($news, 'fr', ['excerptTitle' => 'Grand opening']);   // forks version 2
        $this->contents->removeDraft($news, 'fr');                                    // back to the published draft
        $this->contents->live($news, 'fr_CA');                                        // normalized, along the chain
        $this->contents->status($news);                                               // place, slug and versions per locale
        $this->contents->delete($news);                                               // rows, routes and root
    }
}
```

## Methods

A locale is a `Locale` or its string form. Data uses the keys of the normalized form
([pipeline.md](pipeline.md#submitted-data)): an absent key changes nothing, `null` clears.

| Method | Returns | Does |
|---|---|---|
| `create(string $resourceKey, Locale\|string $locale, array $data = [])` | `ContentReference` | builds a root through `ContentRootFactory`, flushes it (a database-generated identifier exists only then), and writes its first draft in the locale, version 1, `unpublished` |
| `edit(ContentReference, Locale\|string, array $data, ?string $revision = null)` | `void` | edits the draft of the locale, forking a frozen version first ([publication.md](publication.md#editing)) |
| `editAndPublish(ContentReference, Locale\|string, array $data, bool $acceptLosses = false, ?string $revision = null)` | `void` | edits, then publishes, in one transaction: what goes online is what was given, and a refusal leaves the draft as it was |
| `publish(ContentReference, Locale\|string, bool $acceptLosses = false, ?string $revision = null)` | `void` | publishes the locale, then dispatches `PagePublished`; a body that loses content in UJO is refused unless `$acceptLosses` ([publication.md](publication.md#a-publication-that-loses-content-is-refused)) |
| `unpublish(ContentReference, Locale\|string)` | `void` | takes the locale offline, then dispatches `PageRetired`; its route stays |
| `removeDraft(ContentReference, Locale\|string, ?string $revision = null)` | `void` | puts back the draft the locale was last published from |
| `delete(ContentReference)` | `void` | removes every row of the root in both stages and every version, its working copies, every route of it, current and history, then the root: its addresses are free again; dispatches `PageRetired` for each locale that was live |
| `draft(ContentReference, Locale\|string)` | `array<string, mixed>` | the latest draft of the locale, merged over its shared row and normalized |
| `draftRevision(ContentReference, Locale\|string)` | `string` | the revision of that draft, to give back to the method that writes over it |
| `live(ContentReference, Locale\|string)` | `array<string, mixed>` | what a reader of the locale is served, along its declared fallback chain, normalized |
| `list(string $resourceKey)` | `list<ContentReference>` | every root of the kind |
| `status(ContentReference)` | `list<ContentStatus>` | one status per locale of the latest draft version, ordered by locale; empty for a root without draft |
| `single(string $resourceKey)` | `?ContentReference` | the root of a single kind (`phil_content.singles`), `null` before it is created; a kind not declared single is an `InvalidContent` |
| `exists(ContentReference)` | `bool` | whether the root exists |
| `servedLocale(Locale\|string)` | `Locale` | the locale, once `phil_content.locales` is known to serve it |

`ContentStatus` is a readonly value with public `reference`, `locale` (string), `draftVersion` (int), `place`
(`?string`), `slug` (`?string`) and `liveVersion` (`?int`, the version readers of the locale are served).

### Two editors of one draft

A caller that shows a draft and writes it back later — a form, an API — reads its revision first, then the draft, and
gives the revision back:

```php
$revision = $contents->draftRevision($news, 'fr');
$draft = $contents->draft($news, 'fr');

// In the request that saves the form:
$contents->edit($news, 'fr', $submitted, $revision);
```

- When the draft says something else by now, nothing is written and `DraftChanged` is thrown.
- The revision is a digest of the normalized values of the shared and the localized draft rows. The place, the
  version and the publication date are not part of it: saving or publishing the same text keeps the revision. A value
  shared by the locales is, so an edit of it in another locale counts.
- The comparison and the write hold a lock on the root, in one transaction. MySQL, MariaDB and PostgreSQL make the second
  request wait for the first; SQLite has no row lock.
- Called inside a transaction already open, the methods compare with what that transaction sees: on MySQL, open it
  after nothing was read in it, or compare before opening it.
- Without a revision, the last write wins: a migration or a command needs none.

### Errors

Every method that takes a locale refuses one that `phil_content.locales` does not serve, or that is malformed,
with `InvalidDimension`. The refusals of the domain all implement `Phil\Ddd\Exception\DomainError`:

| Exception | When |
|---|---|
| `InvalidDimension` | a locale malformed or not served |
| `InvalidContent` | a submitted value refused, a malformed reference, a second root of a single kind, found before the creation or refused by the store when another creation recorded it meanwhile |
| `DraftChanged` | the draft is no longer the one of the `$revision` given |
| `PublicationLosesContent` | publishing would lose part of the body in UJO, and the losses were not accepted |
| `ContentNotFound` | no root for the reference; no draft or no live row where one is needed; nothing published along the chain |
| `SlugTaken` | the slug is the current address of another root of the same kind in the locale, found before the route is written or refused by the store when another publication took it meanwhile |
| `TransitionRefused` | the workflow does not allow the operation from where the row stands, a guard of the application blocked it, or removing the draft would discard another locale's shared changes |

An unknown resource key throws `InvalidContentMapping`, a `LogicException`: it is a mistake of the caller's code
or configuration.

## Transactions

**Each writing method runs in its own `ContentTransaction`**, nested in the caller's when one is open (a
savepoint on Doctrine). `draft()`, `live()`, `list()` and `status()` only read.

On Doctrine, a failure rolls the transaction back and clears the unit of work — the caller's entities as well,
when the operation is nested in the caller's transaction. A refusal of the domain leaves the entity manager
open; a failure of the database during a flush (a unique index refusing a concurrent publication) closes it, as
`doctrine/orm` closes it whenever a commit fails: a caller that catches the error and writes again resets the
entity manager first (`ManagerRegistry::resetManager()`). See [storage.md](storage.md#transactions).

Two requests at once end in an error of the domain, not of the database, where the bundle knows the key:

- two creations of one single kind: the second is an `InvalidContent`, the entity manager left open;
- two publications that take one slug in one locale: the second is a `SlugTaken`, its message naming the slug and
  the locale; the entity manager is closed by the failed flush, and reading through it still works, which is how
  the administration shows the refusal as it shows a slug found taken.

## From a Doctrine migration

A migration receives the manager through a migration factory of the application, which decorates the one of
DoctrineMigrationsBundle:

```php
namespace App\Migrations;

use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\Version\MigrationFactory;
use Phil\ContentBundle\Application\ContentManager;

final readonly class ContentMigrationFactory implements MigrationFactory
{
    public function __construct(
        private MigrationFactory $inner,
        private ContentManager $contents,
    ) {
    }

    public function createVersion(string $migrationClassName): AbstractMigration
    {
        $migration = $this->inner->createVersion($migrationClassName);

        if ($migration instanceof ContentMigration) {
            $migration->setContentManager($this->contents);
        }

        return $migration;
    }
}
```

```yaml
# config/packages/doctrine_migrations.yaml
doctrine_migrations:
    services:
        Doctrine\Migrations\Version\MigrationFactory: App\Migrations\ContentMigrationFactory
```

`ContentMigration` is the application's own interface (a `setContentManager()` setter), implemented by the
migrations that write content:

```php
final class Version20261102120000 extends AbstractMigration implements ContentMigration
{
    private ContentManager $contents;

    public function setContentManager(ContentManager $contents): void
    {
        $this->contents = $contents;
    }

    public function up(Schema $schema): void
    {
        $about = $this->contents->create('static_page', 'fr', ['slug' => 'a-propos', 'excerptTitle' => 'À propos']);
        $this->contents->publish($about, 'fr');
    }
}
```

The manager writes through the ORM at once, while `addSql()` statements run after `up()` returns: **a migration
that writes content needs its tables created by an earlier migration**, and writes no `addSql()` of its own.
Inside the migration's transaction, each call nests in a savepoint.
