# phil/indexnow-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/indexnow-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/indexnow-bundle)

**Tell search engines at once when a page goes online or offline, in Symfony: IndexNow key file served, addresses sent
after the response.**

phil/indexnow-bundle tells search engines through IndexNow which pages of a Symfony application went online, changed
or went offline. It wires `phil/indexnow` into the application:

- The **sites** and their keys come from the configuration, each key from the secrets.
- The **key file** each search engine reads to check the site is served at `/{key}.txt`, or at the address of
  `key_location`, as `text/plain`; any other key, host or path answers 404.
- Each `PagePublished` and `PageRetired` of `phil/publishing` **queues** its canonical address, when the page is
  indexable and its host declared.
- The queue is **submitted once the work is over**: after the response is sent (`kernel.terminate`), after a console
  command, and after each message a Messenger worker handles. A visitor never waits for IndexNow, and a burst of
  pages published by one request is one submission per host. An endpoint busy or out of reach is asked again a minute
  later, then less and less often.

Use it in a site whose pages are published through `phil/publishing` and that wants Bing, Yandex, Seznam or Naver to
crawl them at once. The library alone suits an application without Symfony.

**What it does not do**: no submission to Google, which does not read IndexNow; no queue kept between processes, so an
address the endpoint refused for now waits for a later flush of the same process.

## Status

| Part | State |
|---|---|
| `PhilIndexnowBundle` and its configuration `phil_indexnow` | Implemented and tested |
| `KeyFileController` and `config/routes.php`: the key file | Implemented and tested |
| The listener of `PagePublished` and `PageRetired` | Implemented and tested |
| `FlushIndexNow`: the submission after the response, a command or a message, further apart after a failure | Implemented and tested |
| The Flex recipe | Implemented and tested |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the key and the route. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Extension points](doc/extension-points.md) | The services to replace, the events listened to, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, and testing an application that publishes pages. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\IndexnowBundle\PhilIndexnowBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_indexnow.yaml
phil_indexnow:
    sites:
        - { host: example.org, key: '%env(INDEXNOW_KEY)%' }
```

```yaml
# config/routes/phil_indexnow.yaml
phil_indexnow:
    resource: '@PhilIndexnowBundle/config/routes.php'
```

```sh
php -r 'echo bin2hex(random_bytes(16)), PHP_EOL;'
php bin/console secrets:set INDEXNOW_KEY
```

## Requirements

PHP 8.5 or later, Symfony 8.2.2 or later, `phil/indexnow`, `phil/publishing` and `phil/url`; an HTTP client such as
`symfony/http-client` to submit.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
