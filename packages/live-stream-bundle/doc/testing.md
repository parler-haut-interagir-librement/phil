# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network: the Owncast status is read through
Symfony's `MockHttpClient`, the time from a `MockClock`. In the monorepo, Infection holds the package at 100 % of
covered mutants.

The fuzz target `live-stream-playlist`, in `tests/Fuzz`, reads any bytes as a recording's playlist and verifies that
they are refused with `InvalidPlaylist`, or read into a timeline whose segments follow one another, whose gaps lie
inside it, and from which every place resumes inside it or nowhere.

The steps of the Stimulus controller run under Node's test runner, from the package's directory:

```sh
node --test tests/js
```

## Testing code that uses a stream

Build the `LiveStream` in the test and call `recordStatus()` to put it in the phase you need. Give `StatusRefresher`
your own `LiveStatus` that answers what the test sets, and a `MockClock`.
