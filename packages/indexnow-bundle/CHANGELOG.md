# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/indexnow-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.0-alpha.

### Added

- `PhilIndexnowBundle` and its configuration `phil_indexnow`: the sites and their keys, read from the secrets at run
  time, the endpoint, the wait and the HTTP client of `HttpSubmissionSender`; the service `IndexNow` public, logged on
  the Monolog channel `indexnow`.
- `KeyFileController` and `config/routes.php`: the key file of the host asked at `/{key}.txt`, or under the prefix of
  a `key_location`, as `text/plain` kept a day; 404 for any other key, host or path.
- `IndexNowListener` of `phil/indexnow` on `PagePublished` and `PageRetired` of `phil/publishing`.
- `FlushIndexNow`: the queue submitted after the response (`kernel.terminate`), a command and each message a Messenger
  worker handles, last among the listeners, only when it holds an address; after a failure, a minute later, then less
  and less often up to an hour; what goes wrong is logged and fails neither the command nor the message.
- The Flex recipe `recipe/0.1`: the bundle, its configuration turned off in `dev` and `test`, the route and
  `INDEXNOW_KEY`.
- The documentation in `doc/`, one file per topic, indexed by the README, with its French mirror.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
