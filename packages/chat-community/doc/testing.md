# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a network: the Discord adapter answers through symfony/http-client's
`MockHttpClient`, and announcements go through the real Discord transport of symfony/notifier, so the tests read the
body Discord would receive. In the monorepo, Infection holds the package at 100 % of covered mutants.

## The fuzz target

`chat-community-discord` gives any input to every reader of `DiscordPayloads`: each reads it or refuses it with
`UnexpectedResponse`, nothing else. Its corpus, a member, a widget and an event, is under `tests/Fuzz/corpus`.

```sh
composer fuzz -- chat-community-discord
```
