# Testing

| Area | What is covered |
|---|---|
| `Url` | Every accepted and refused form, normalisation, length limits, hyphens in third and fourth place of a label, `isOn()`, `display()`, `segments()`, the same results under a UTF-8 locale |
| `HostDisplay` | A host in its own letters or in ASCII, with ICU's spoof checker and without one; a plain ASCII host never checked |
| `ServiceUrl`, `ServiceHosts` | Declared and undeclared hosts, names, IPv4 and IPv6 addresses, the rules kept from `Url`, references resolved on the same service or refused |
| `KnownUrlType` | Each domain of each kind, Mastodon profiles and look-alikes, labels |
| `UrlTypes`, `TypedUrl` | Detection among sets in order, an application's kinds before or after the international ones, refusals |

Infection holds the library at 100 % of mutants killed.

```sh
vendor/bin/phpunit packages/url/tests
```

The suite also passes on PHP without `ext-intl`, where `symfony/polyfill-intl-idn` converts the hosts: the expected
display of an international host is then its ASCII form, and the tests that need ICU's spoof checker are skipped.
Install the package on its own, outside the monorepo, whose root stands in for the Symfony polyfills, and run PHPUnit
with a PHP that leaves `ext-intl` out.

## Fuzzing

The fuzz target `url-service-addresses`, in `tests/Fuzz/`, feeds `Url::fromString()`, `ServiceHosts`,
`ServiceUrl::fromString()` and `resolve()` with inputs nobody wrote, from the seeds of
`tests/Fuzz/corpus/url-service-addresses`: each returns an address that reads back as itself, on a declared host and on
the same service, or throws `InvalidUrl`, never another exception. From the monorepo root:

```sh
composer fuzz -- url-service-addresses
```

The fuzz target `url-shown-addresses` feeds `ShownAddress::of()` and `in()` with any text, from the seeds of
`tests/Fuzz/corpus/url-shown-addresses`: the address shown is at most 100 characters on one line, holds neither a
query nor a fragment, and an absolute address is its origin alone, `/` or `/…` after it; the text is on one line.
Neither throws.

```sh
composer fuzz -- url-shown-addresses
```

The fuzz target `url-trusted-redirects` feeds `TrustedRedirects::target()` with any target, from the seeds of
`tests/Fuzz/corpus/url-trusted-redirects`: the address it gives is on the page's origin or the trusted one, never
another, and `withoutTracking()` keeps its origin, path and fragment and no tracking parameter. Neither throws.

```sh
composer fuzz -- url-trusted-redirects
```

## Benchmarks

The benchmarks in `tests/Benchmark/` measure `Url::fromString()`, `display()` and an import — reading then `withoutTracking()` — on short, typical, uppercase, tracked, international and long addresses, default ports among them, and on a refused one; [the figures](links-and-redirects.md#measuring-the-normalisation).
They also measure the detection of a kind, the public suffix list, read then asked, and what a page does with its links:
`resolve()`, `TrustedRedirects`, `withCampaign()`, `equals()` and `ShownAddress`. From the monorepo root:

```sh
composer bench -- packages/url/tests/Benchmark
```
