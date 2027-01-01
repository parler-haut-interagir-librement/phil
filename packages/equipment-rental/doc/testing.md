# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs on the stores in memory, without a kernel, a database or a network. One of its
tests draws rentals at random and checks that the next span given is the first one accepted. Another follows a room with
the real services of `phil/reservation-bundle`, as in [Renting](renting.md#the-accessories-of-a-room).

## Testing an application

The stores in memory and `Symfony\Component\Clock\MockClock` run the whole library without a database: the
[quick start](../README.md#quick-start) is a complete example. Two things they do not show, and that the application
tests on its own database:

- `Rentals::exclusively()` in memory locks nothing: run two requests for the last piece at the same time, and check
  that one is refused;
- it undoes nothing either: make a movement of the stockroom fail during a handover, and check that the rental did not
  leave.
