# Transfers

## Pulling a package

`PackagePuller::pull($source, $roots, $depth)` asks the export of a configured source for the package of these items,
`GET <url>?root[0]=page:42&depth=3` with `Authorization: Bearer <token>`. The request goes through phil/safe-http:
private and reserved addresses are refused, every redirect is checked, the token never leaves the source's own scheme,
host and port, and the read stops at 64 MiB and at the configured times. The token is reusable and opens the source's
export: it travels over HTTPS only. The configuration refuses an export on `http`, and the puller checks it again just
before sending, unless the source is on `localhost` or a name under `.localhost` with `allow_localhost`, where the
token never crosses a network. The answer must be `200` with `application/json`, whole: otherwise `PullFailed`, and
nothing is kept.

```sh
bin/console phil:content-transfer:pull site-a page:42 page:43 --depth=2
```

## Receiving a file

`ContentTransfers::receive($json, $source, $expectedOrigin)` takes a package written to a file by the source site.

```sh
bin/console phil:content-transfer:receive package.json --origin=site-a.example
```

## What is trusted

A package is read by `PackageJson::decode()` of the library, without trust: its size, its depth, its items, its
addresses on the source site and the bytes of its media, checked against their size and SHA-256. A package pulled from
a source, or received with `--origin`, must carry that site's identifier, or `ForeignPackage` refuses it: the identity
map is kept by source site, and a package that named another site would update the records that came from it.

The package is kept as received, with its SHA-256, and read again the same way before its preview and its import.

## Previewing and importing

```sh
bin/console phil:content-transfer:import 01JD5Z… --dry-run
bin/console phil:content-transfer:import 01JD5Z…
```

`ContentTransfers::preview()` gives, item by item, what the import would do — create, update, keep, link, skip,
missing, unresolved — and the links that will still point to the source site; it writes nothing.
`ContentTransfers::import()` applies it with the configured rules, or others given, records in the receipt how many
items each action had and how many links were left, then lets the package go unless `keep_packages` is true. A
package let go is pulled again to be imported again: the identity map makes it an update.

An import writes what its package holds, even over a later version. The command warns when a package exported later was
imported from the same site. It compares packages, not pages: read the preview before going on.
`ContentTransfers::newerExport()` gives the application the instant of that later export.

## The export

The source site answers `GET /content-transfer/export?root[]=page:42&depth=2`:

- without a token it knows — the header `Authorization: Bearer <token>`, one of `export.tokens` of 32 bytes or more,
  compared in constant time —, `401` with `WWW-Authenticate: Bearer` and no body;
- with no root, a root that is not `kind:id`, an item the source site does not give, or a depth that is not a whole
  number from 0 to `max_depth`, or a package past 10 000 items or whose media files pass `max_bytes` in base 64, `400`
  with the reason in plain text;
- otherwise `200`, the package in JSON, never cached.

Without `depth`, the export follows references to `max_depth`. The source site gives only the items that may leave
it: the export follows what `load()` returns.
