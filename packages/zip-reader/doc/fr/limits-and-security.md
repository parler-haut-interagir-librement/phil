<!-- phil-dev source-sha256=159d8a569c8533480330d4b98d4a3798a705c9cb9f6865a047e5310b998d6393 -->
# Limites et sécurité

Une archive que quelqu'un envoie peut être faite pour nuire au serveur qui la lit. La bibliothèque traite chaque archive
ainsi.

## Les limites

| Argument de `Limits` | Défaut | Borne |
|---|---|---|
| `archiveBytes` | 512 Mio | La taille de l'archive elle-même |
| `entries` | 10 000 | Ses entrées, répertoires compris |
| `entryBytes` | 256 Mio | La taille d'un fichier une fois décompressé |
| `totalBytes` | 2 Gio | La taille de tous les fichiers une fois décompressés |
| `ratio` | 200 | Combien de fois un fichier de plus de 1 Mio peut être compressé |
| `readBytes` | 4 Gio | Les octets lus d'une archive ouverte |

Un fichier lu deux fois compte deux fois dans `readBytes` : un manifeste qui nomme mille fois le même gros fichier est
arrêté. Chaque limite est acceptée à sa valeur exacte. **Les défauts sont élevés** : réglez ce que votre application
attend. Pour les documents d'inconnus, voici un début :

```php
use Phil\ZipReader\Limits;
use Phil\ZipReader\ZipReader;

$reader = new ZipReader(new Limits(
    archiveBytes: 20 * 1024 * 1024,
    entries: 1_000,
    entryBytes: 20 * 1024 * 1024,
    totalBytes: 100 * 1024 * 1024,
    readBytes: 100 * 1024 * 1024,
));
```

`ratio` change rarement : baissez-le quand les fichiers sont déjà compressés, des images par exemple. PHP borne un envoi
avant que la bibliothèque le voie : réglez aussi `upload_max_filesize` et `post_max_size`.

L'extension zip lit tout le répertoire de l'archive à l'ouverture, avant que le nombre d'entrées soit connu. Cette
mémoire échappe à `memory_limit`, et seul `archiveBytes` la borne. Gardez cette limite basse pour les fichiers
d'inconnus.

## Ce qui fait refuser une archive

| Vérification | Refusé |
|---|---|
| Nom d'une entrée | Vide, de plus de 1 024 octets, de plus de 32 segments, pas en UTF-8, absolu, avec un segment `.` ou `..`, une barre oblique inverse, un deux-points ou un caractère de contrôle |
| Deux noms | Les mêmes, ou différents seulement par la casse |
| Lien symbolique | Tous |
| Entrée chiffrée | Toutes |
| Tailles et taux | Au-delà des limites, ou négatifs |
| Tailles compressées | Plus, ensemble, que ce que l'archive contient : des entrées qui partagent les mêmes données |

Un chemin dangereux est refusé, jamais nettoyé. La bibliothèque n'écrit jamais un fichier sous un nom choisi par
l'archive.

Le nom vérifié est celui que donne l'extension zip, et que garde ensuite `Entry` : coupé à un octet nul s'il en a un, et
lu en CP437, l'encodage de DOS, quand l'archive ne dit pas qu'il est en UTF-8 et qu'il ne l'est pas. Un autre programme
peut montrer le nom brut.

## Ce qui fait refuser un fichier

Un fichier est lu jusqu'à la taille que son entrée annonce, et la lecture s'arrête au premier morceau qui la dépasse.
Une taille ou une somme de contrôle qui ne correspond pas, ou des données impossibles à décompresser, donnent
`ArchiveProblem::Corrupt`. Les avertissements de l'extension zip n'atteignent jamais le gestionnaire d'erreurs de
l'application.

## Ce qui n'est pas vérifié

- **Ce qu'un fichier contient.** Une image peut être un script. Vérifiez son type, et analysez-la si vous la servez.
- **Les autres formes d'un nom.** Deux noms qu'une personne lit pareils, l'un avec un accent composé et l'autre avec un
  accent séparé, sont deux fichiers. Les noms que Windows réserve, comme `CON`, sont acceptés, de même que les noms à
  caractères invisibles ou qui changent le sens du texte, ce qui peut cacher une extension. Ne rangez pas un fichier
  sous son propre nom.
- **Un fichier qui porte le nom d'un dossier.** Une archive peut contenir `a` et `a/b`.
- **Qui a fait l'archive.** Une somme de contrôle montre qu'un fichier est entier, pas qu'il est honnête.
