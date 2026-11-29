# Installation

| Requirement | Version | Why |
|---|---|---|
| PHP | 8.5 or later | The floor the bundle declares and is tested on |
| Symfony | 8.2 or later | The dependency injection and the configuration |
| Doctrine ORM | 3.8 or later | The programs, profiles, mentorships, meetings and notes are entities, sorted by PHP's `SortDirection` |
| Doctrine DBAL | 4.6 or later | The moments in its `datetime_utc_immutable` type |
| `symfony/uid` | 8.2 or later | The identifiers, UUID version 7 |
| `symfony/polyfill-php86` | 1.43 or later | PHP's `SortDirection` on PHP 8.5 |

```sh
composer require phil/mentoring-bundle
```

With Symfony Flex, the recipe registers the bundle; its defaults need no configuration file. Without Flex, register
the bundle in `config/bundles.php`:

```php
// config/bundles.php
return [
    // …
    Phil\MentoringBundle\PhilMentoringBundle::class => ['all' => true],
];
```

The bundle maps its entities in DoctrineBundle on its own. Create the tables `phil_mentoring_program`,
`phil_mentoring_profile`, `phil_mentoring_mentorship`, `phil_mentoring_meeting` and `phil_mentoring_note` with the
application's migrations:

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

The service reads the time from the `clock` service, which FrameworkBundle registers with `symfony/clock`, and sends
its events through the `event_dispatcher` service when there is one.
