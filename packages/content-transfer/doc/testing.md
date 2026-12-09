# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network: the identifiers, kinds, sites and
field names, the items and their fields, references and media files, the source site and its base addresses, the
packages and the agreement of their parts, the JSON document read and refused, the export and its bounds, the rules,
the preview and every action, the import in two passes, the identity map, and the links rewritten or reported. In the
monorepo, Infection holds the package at 100 % of covered mutants.

Two fuzz targets, run by `phil-dev fuzz` from the seeds of `tests/Fuzz/corpus`, feed the library inputs nobody wrote:
`content-transfer-package`, documents read as packages, which give a package or `InvalidPackage` and read back the
same; and `content-transfer-links`, texts whose links are rewritten, which never throw and leave only addresses of the
source site.

The benchmark `ContentTransferBench` measures, on a thousand pages each linking five others, the reading of the
package, its preview and import, and the links of one body rewritten.

## Testing code that transfers content

Give the services a source site and a target site of your own, in memory, and an `InMemoryIdentityMap`:

```php
$exporter = new Exporter($sourceSite, new MockClock('2026-12-05 10:00:00'));
$package = $exporter->export(new Origin('site-a', ['https://site-a.example']), [new ItemRef('page', '1')]);

$identities = new InMemoryIdentityMap();
$plan = new Planner($targetSite, $identities)->plan($package);
$report = new Importer($targetSite, $identities)->apply($plan);

self::assertSame(Action::Update, new Planner($targetSite, $identities)->plan($package)->steps[0]->action);
```

To transfer between two sites on `localhost`, build `Origin` with `allowLocalhost: true`, and read packages with
`PackageJson::decode($json, allowLocalhost: true)`.
