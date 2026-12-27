<!-- phil-dev source-sha256=4c3ea4735fcdba2849db49d55d98efb9c2cdaf0129485630da58d1597a43dd89 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

Ils écrivent des archives et les relisent, falsifient des manifestes et des fichiers ZIP, et relisent avec `phil/markup`
chaque texte Markdown qu'ils écrivent. Deux cibles de fuzzing, lancées par `phil-dev fuzz` dans le monorepo, donnent à la
lecture des archives que personne n'a écrites, et à l'écriture du Markdown des textes que personne n'a écrits.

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
