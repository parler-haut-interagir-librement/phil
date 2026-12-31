# Testing

The tests of the bundle cover the services, the pages through a kernel, the integrations, the configuration, the recipe and
the two catalogues.

The services run on SQLite, and on MySQL, MariaDB and PostgreSQL when `PHIL_TEST_MYSQL_URL`, `PHIL_TEST_MARIADB_URL` and
`PHIL_TEST_POSTGRESQL_URL` name a server. There, separate processes record an absence and book the same time at once:
the reservation is refused, or the page of the absence lists it.

Not tested: the pages in a browser, with a keyboard and with a screen reader.

## In your application

Give the tests a `HolidaySource` of their own, so that none reads the network:

```yaml
# config/services_test.yaml
services:
    Phil\Availability\Contract\HolidaySource:
        class: App\Tests\FixedHolidays
```

A resource is away when `Reservations::check()` says `ViolationCode::Unavailable`.
