# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

| Suite | What it covers |
|---|---|
| `tests/Unit` | Every service on SQLite: profiles, events, talks, availability, slides, links, feedback and messages, each refusal, a listener or a server that fails, two requests at once; the forms, the controllers, the configuration and the services. |
| `tests/Functional` | The bundle in an application: the whole way of a speaker and of an attendee, every form refused, a member whose profile closes, a person erased, an entity manager of its own, an application without Twig, Messenger or the Mailer. |
| `tests/Integration` | The tables on MySQL 8.4, MariaDB 11.8 and PostgreSQL 17, the keys compared byte by byte, and four processes that do the same thing at the same instant. |
| `tests/Browser` | The pages in Chrome: with the keyboard and without JavaScript, 320 pixels wide, checked by axe-core in English and in French. |

The integration suite reads `PHIL_TEST_MYSQL_URL`, `PHIL_TEST_MARIADB_URL` and `PHIL_TEST_POSTGRESQL_URL`; the tests of
a server without its variable are skipped. The migration that `doctrine:migrations:diff` writes was run on MariaDB 11.8,
up and down, and leaves nothing to change.

## Testing an application

Test your `AttendeeDirectory` above all: a person registered to the talk, one registered to another, and a page that
begins after the last person. The time comes from the service `clock`: `Symfony\Component\Clock\MockClock` opens the
feedback without waiting for the end of the talk.
