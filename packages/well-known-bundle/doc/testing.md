# Testing

| Area | What is covered |
|---|---|
| `WellKnownPath` | Names, absolute paths, route names, the bounds, every refused path |
| `SecurityTxt` | Every field and its order, the required ones, each refused value, `Expires` dates and days the calendar lacks |
| `WebFingerQuery`, `WebFingerResource` | `acct:`, `https:` and other schemes, normalization, repeated `rel`, the bounds, every refused query |
| `WebFingerDescriptor`, `WebFingerLink`, `WebFinger`, `StaticWebFingerResolver` | The JRD written, merging, filtering by relation, resolvers in order |
| `NodeInfo`, `NodeInfoSoftware`, `NodeInfoUsage`, `ConfiguredNodeInfoProvider` | The 2.1 document, empty objects, every refused value |
| `Did` | DIDs, methods, the bounds |
| The documents | Bodies, media types, CORS, redirects, signing, hosts, `400` and `404` |
| `WellKnownController` | Cache headers, `ETag` and `304`, a document's own cache, errors and redirects, an unknown document |
| `WellKnownRouteLoader` | Routes, methods, defaults, the cache resource, the type |
| `PhilWellKnownBundle`, `WellKnownServices`, `WellKnownPass` | Defaults, every document, files, every refused configuration, file and tag |
| `SecurityTxtExpiryCheck` | Up, degraded from the warning, down from `Expires`, the days rounded up, the date in UTC, the refused warning, its registration |
| A whole application | Every document served with its headers, `304` and `HEAD`, the bodies, the signer, WebFinger with a resolver, `change-password`, `405`, every address a `404` when its document is off, and the expiry among the checks of phil/monitoring-bundle |

```sh
vendor/bin/phpunit packages/well-known-bundle/tests
```

## Fuzzing

Each target throws `InvalidValue` on what it refuses, and nothing else:

| Target | What it is given | What holds when it is not refused |
|---|---|---|
| `webfinger-query` | Text read as a WebFinger query | The resource reads back to the same URI |
| `mta-sts-policy` | A mode, a `max_age` and MX patterns, one per line | The file holds exactly the lines of its policy, each ended by CRLF, and reads back to itself |
| `security-txt-comments` | Comments of `security.txt`, separated by NUL | Each comment is written on its own line after a `#`, and none adds a line, a field or a character that may end a line |
| `tdmrep-rules` | Rules of `tdmrep.json`, one per line: `1` or `0`, a location, a policy | The file holds exactly the rules given, in their order; each location is a path of ASCII whose only `$` ends it, given once; a policy is an `https://` URL beside a reservation |

From the monorepo root:

```sh
PHIL_DEV_PACKAGES=well-known-bundle composer fuzz
```

## Benchmarks

`WebFingerBench` serves a WebFinger query among 1,000 accounts, an unknown account, and a fixed document, through the
controller:

```sh
composer bench -- packages/well-known-bundle/tests/Benchmark
```
