<!-- phil-dev source-sha256=378d7e0f7a502b586a4b6859468f3000d341b8f7eb4d8893fc264caadf7827ab -->
# Tests

## Les tests du paquet

Les tests du paquet ne sont pas encore écrits : un seul test vérifie son chargement automatique.

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

## Tester du code qui utilise des archives

Tout s'exécute en mémoire, sauf un fichier temporaire par archive. Donnez à l'import un site cible à vous et
l'`InMemoryIdentityMap` de `phil/content-transfer` :

```php
$export = new ArchiveWriter($models)->write($package);
$archive = new ArchiveReader($models)->read($export->bytes);

$importer = new ArchiveImporter($targetSite, new InMemoryIdentityMap(), $models);
$preview = $importer->preview($archive);

self::assertSame(1, $preview->count(Outcome::Created));
```

Pour des sites sur `localhost`, construisez `Origin` et `ArchiveReader` avec `allowLocalhost: true`.
