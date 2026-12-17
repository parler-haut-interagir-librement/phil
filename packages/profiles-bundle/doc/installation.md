# Installation

```sh
composer require phil/profiles-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\ProfilesBundle\PhilProfilesBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with `ext-dom` and `ext-mbstring`, Symfony 8.2.2 or later, and Doctrine ORM 3.8 or
later for the Doctrine store.

## The services the bundle reads

| Service | When | Option to name another |
|---|---|---|
| `doctrine.orm.default_entity_manager` | `store: doctrine`, the default | `entity_manager` |
| A `Phil\UserBlocks\UserBlocks` of `phil/user-blocks` | To keep a profile from the members its owner blocks | `user_blocks` |
| `http_client` | `link_verification` enabled without a checker of the application's own | `link_verification.http_client` |
| `event_dispatcher` | When the application has one; the events go nowhere otherwise | — |

## The tables

With Doctrine, the bundle adds its attribute mapping to the ORM and keeps three tables: `phil_profiles_profile`,
`phil_profiles_field` and `phil_profiles_name_change`. Generate the migration with Doctrine Migrations as for the
application's own entities.
