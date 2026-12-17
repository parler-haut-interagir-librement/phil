# Installation

```sh
composer require phil/wiki-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\WikiBundle\PhilWikiBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later, Symfony 8.2.2 or later and Doctrine ORM 3.8 or later.

## The tables

With DoctrineBundle, the bundle adds the mapping of its entities, by attributes, to the default entity manager. Five
tables hold the wiki: `phil_wiki_page`, `phil_wiki_revision`, `phil_wiki_link`, `phil_wiki_redirect` and
`phil_wiki_category`. Create them with a migration:

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Every instant is mapped as `datetime_utc_immutable`, and the queries that compare instants pass the same type: a web
server, a console command and a Messenger worker running in different time zones read the same instant. The SQL type is
the one of `datetime_immutable`. An instant read back is in UTC; display it in the reader's time zone, as Twig's `date`
filter does.

## Collaborative editing

To let several people edit one page at once, install `phil/edit-lock-bundle` and enable the block store, as
[Collaborative editing](collaborative-editing.md) explains:

```sh
composer require phil/edit-lock-bundle
```
