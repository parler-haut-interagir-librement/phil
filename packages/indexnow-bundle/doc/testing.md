# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel nor a network: it reads the services the configuration
registers and the Flex recipe. The functional suite, under `tests/Functional`, boots a small application with two
sites and a `MockHttpClient`: the key files, the 404 of any other key or host, the queue filled by the events of
`phil/publishing` and submitted after the response, a command and a message. In the monorepo, Infection holds the
package at 100 % of covered mutants.

## Testing an application that publishes pages

The recipe turns the bundle off in `test`: no test submits. To test that a page is announced, turn it on with a
`MockHttpClient` as its client and read the requests it was given:

```yaml
# config/packages/test/phil_indexnow.yaml
phil_indexnow:
    enabled: true
    sites:
        - { host: example.org, key: 0123456789abcdef }
    http_client: test.indexnow_client

services:
    test.indexnow_client:
        class: Symfony\Component\HttpClient\MockHttpClient
        public: true
```
