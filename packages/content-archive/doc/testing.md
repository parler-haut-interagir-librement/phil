# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

They write archives and read them back, forge manifests and ZIP files, and read every Markdown text they write with
`phil/markup`. Two fuzz targets, run by `phil-dev fuzz` in the monorepo, give the reader archives nobody wrote and the
Markdown writer texts nobody wrote.

## Testing code that uses archives

Everything runs in memory but one temporary file per archive. Give the importer a target site of your own and the
`InMemoryIdentityMap` of `phil/content-transfer`:

```php
$export = new ArchiveWriter($models)->write($package);
$archive = new ArchiveReader($models)->read($export->bytes);

$importer = new ArchiveImporter($targetSite, new InMemoryIdentityMap(), $models);
$preview = $importer->preview($archive);

self::assertSame(1, $preview->count(Outcome::Created));
```

For sites on `localhost`, build `Origin` and `ArchiveReader` with `allowLocalhost: true`.
