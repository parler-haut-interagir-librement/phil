<!-- phil-dev source-sha256=e7526f1f95a81157532212c6dc89b5ca1458634ebd903fb533be433f868497ec -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

Les tests de `tests/Unit` s'exécutent sans noyau, sans base de données et sans réseau. Ils fabriquent eux-mêmes
leurs archives, honnêtes ou mensongères, dans le répertoire temporaire du système.

La cible de fuzz `zip-reader`, dans `tests/Fuzz`, lit n'importe quels octets comme une archive et vérifie qu'ils donnent
des fichiers dans les limites ou un `ArchiveRefused`, et rien d'autre.

## Tester votre application

Écrivez les archives de vos tests avec `ZipArchive`, et ouvrez-les avec les `Limits` de votre application. Deux cas
méritent un test chez vous : une archive refusée, dont la raison arrive à la personne dans sa langue, et un fichier
refusé en cours de route, dont la cible est effacée :

```php
use Phil\ZipReader\Exception\ArchiveProblem;
use Phil\ZipReader\Exception\ArchiveRefused;

$zip = new ZipArchive();
$zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$zip->addFromString('../evil.php', '');
$zip->close();

try {
    $reader->open($path);
} catch (ArchiveRefused $refused) {
    assert(ArchiveProblem::UnsafePath === $refused->reason);
}
```
