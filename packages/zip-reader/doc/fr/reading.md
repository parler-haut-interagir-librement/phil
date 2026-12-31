<!-- phil-dev source-sha256=493f9f5a36c27eb1ea9b6a7cc1d4d9feebf11c4e936c279b0fb718e072a8326b -->
# Lire une archive

## Ouvrir

`ZipReader::open()` prend le chemin d'un fichier, `openString()` les octets d'une archive. La seconde les garde dans un
fichier temporaire, retiré quand l'archive est fermée ou oubliée.

Les deux vérifient tout le répertoire de l'archive : chaque nom, chaque taille, chaque taux. Un objet `Archive` a passé
ces vérifications, et ses fichiers ne sont pas encore décompressés.

## Lister

```php
foreach ($archive->entries() as $entry) {
    echo $entry->name, ' ', $entry->bytes, "\n";
}
```

`files()` donne seulement les noms. Les répertoires sont laissés de côté.

Quand une personne compresse de nouveau un dossier, macOS et Windows y ajoutent leurs propres fichiers : `__MACOSX/`,
`.DS_Store`, `Thumbs.db`, `desktop.ini`. Ils sont listés comme les autres. Une application qui refuse les fichiers
qu'elle n'attend pas les laisse de côté avec `EntryPath::isSystemFile()`.

## Lire

`read()` donne un fichier entier. Passez `maxBytes` quand vous savez quelle taille il devrait avoir : 4 Mio au plus pour
un manifeste, par exemple.

Pour un fichier trop gros pour la mémoire, `chunks()` le donne par morceaux :

```php
use Phil\ZipReader\Exception\ArchiveRefused;

$target = fopen('/path/to/private/picture', 'wb');

try {
    foreach ($archive->chunks('files/0001.webp') as $chunk) {
        fwrite($target, $chunk);
    }
} catch (ArchiveRefused $refused) {
    unlink('/path/to/private/picture');

    throw $refused;
} finally {
    fclose($target);
}
```

La taille et la somme de contrôle ne sont connues qu'après le dernier morceau : **jetez ce que vous avez écrit quand la
lecture est refusée**. Choisissez vous-même le nom du fichier écrit, jamais celui de l'entrée.

## Compter les valeurs d'un JSON

Un petit fichier JSON peut prendre cent fois sa taille une fois décodé. `JsonValues` compte d'abord ses valeurs, pour
tous les fichiers d'une archive ensemble :

```php
use Phil\ZipReader\JsonValues;

$values = new JsonValues(limit: 500_000);

foreach (['manifest.json', 'pages.json'] as $name) {
    $json = $archive->read($name, maxBytes: 4 * 1024 * 1024);
    $values->add($json);
    $data[$name] = json_decode($json, true, 64, \JSON_THROW_ON_ERROR);
}
```

## Les refus

| Exception | Signifie |
|---|---|
| `ArchiveRefused` | L'archive ou un de ses fichiers n'est pas lu. `$reason` est un `ArchiveProblem` ; `$entry` et `$limit` le complètent. |
| `ArchiveClosed` | Votre code lit après `close()`. |
| `InvalidLimits` | Votre code règle une limite sous 1. |
| `TemporaryFileFailed` | Le serveur ne peut pas écrire le fichier temporaire d'`openString()`. |

Traduisez `$reason` pour la personne qui a envoyé l'archive. Le message s'adresse à un développeur. Il contient le nom
de l'entrée, choisi par l'archive : ses caractères cachés sont remplacés et il est coupé à 120 colonnes, mais il reste à
échapper dans une page.
