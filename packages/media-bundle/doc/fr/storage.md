<!-- phil-dev source-sha256=a5df239f521d0d4e1d12fafd50e3d22706386163b92bfe2c665a293e2f37009f -->
# Stockage

Les fichiers sont gardés par clé : un original sous `originals/{id}/{version}/{stored name}`, un rendu sous
`formats/{id}/{version}/…`. Le port est `MediaStorage` (`write()`, `read()`, `deletePrefix()`), avec deux adaptateurs.

Le nom stocké est le nom sûr du fichier jusqu'à son premier point, suivi de l'extension du type trouvé dans ses octets,
d'après `FileInfo::STORED_EXTENSIONS` : `photo.php.jpg` est stocké `photo.jpg` quand c'est un JPEG. Le nom sûr est le
slug ASCII de chaque partie du nom entre ses points : `été.jpg` donne `ete.jpg` et `日本.png` donne `ri-ben.png`. La
liste contient des images, des documents de bureautique, de l'audio, de la vidéo et des archives qui ne contiennent
aucun programme ; un type absent de cette liste (une page, un script, un document SVG ou XML, une archive Java, un
document à macros, tout type inconnu) est stocké en `.bin`. Aucune extension du
nom envoyé n'atteint le stockage : un répertoire ou un compartiment qu'un serveur web sert par erreur ne garde aucun
script qu'il exécuterait ni aucune page qu'un navigateur ouvrirait.

## Un répertoire

Par défaut, `FilesystemStorage` garde les fichiers dans `storage_dir`, `%kernel.project_dir%/var/media`. Une clé qui
contient `..`, ou qui commence par une barre oblique, est refusée avant d'atteindre le disque. Un fichier est écrit
dans un fichier temporaire puis renommé : un lecteur voit l'ancien fichier ou le nouveau, jamais la moitié. Une clé
effacée qui est un lien symbolique est retirée seule, sans les fichiers vers lesquels elle pointe. Un fichier qui ne
peut être écrit, ou une clé qui ne peut être effacée, est une `InvalidMedia` qui porte l'`IOException` de
`symfony/filesystem` comme exception précédente.

## Flysystem

Avec `filesystem`, les fichiers sont plutôt gardés sur un système de fichiers Flysystem, par `FlysystemStorage` : le
service nommé doit être un `League\Flysystem\FilesystemOperator`. Les mêmes clés sont refusées, et un échec du système
de fichiers est une `InvalidMedia` qui porte l'exception de Flysystem comme exception précédente.

```yaml
# config/packages/phil_media.yaml
phil_media:
    filesystem: media.storage
```

Un répertoire local, avec `league/flysystem-local` :

```yaml
# config/services.yaml
services:
    media.storage.adapter:
        class: League\Flysystem\Local\LocalFilesystemAdapter
        arguments: ['%kernel.project_dir%/var/media']
    media.storage:
        class: League\Flysystem\Filesystem
        arguments: ['@media.storage.adapter']
```

Un compartiment S3, avec `league/flysystem-aws-s3-v3` :

```yaml
services:
    media.s3:
        class: Aws\S3\S3Client
        arguments:
            - version: latest
              region: '%env(AWS_REGION)%'
    media.storage.adapter:
        class: League\Flysystem\AwsS3V3\AwsS3V3Adapter
        arguments: ['@media.s3', '%env(MEDIA_BUCKET)%', 'media']
    media.storage:
        class: League\Flysystem\Filesystem
        arguments: ['@media.storage.adapter']
```

Les fichiers sont toujours servis par `MediaController`, à des URL signées : le compartiment reste privé, et un CDN
devant l'application garde les réponses, puisque leurs URL portent la version, en redemandant chaque fois à
l'application si le média est toujours là (voir [Formats](formats.md)). Un système de fichiers défini par
`league/flysystem-bundle` fonctionne de la même façon : nommez son service.

## Lecture en flux

Les deux adaptateurs implémentent aussi `StreamingMediaStorage`, qui ajoute `readStream()` : le fichier comme un flux
lisible, ou `null` s'il n'y en a pas. `FilesystemStorage` ouvre le fichier sur le disque, `FlysystemStorage` demande son
`readStream()` au système de fichiers : un fichier dans un seau S3 est donc lu à mesure qu'il arrive.
`MediaLibrary::readOriginal()` et `MediaLibrary::copyOriginalTo()` lisent par ce moyen, et la mémoire qu'utilise un
*worker* reste constante, quelle que soit la taille du fichier : voir [La médiathèque](library.md#lire-loriginal).

`MediaController` sert de la même façon l'audio, la vidéo, les PDF et les autres fichiers. Un stockage qui ne sait pas se
déplacer, comme S3, lit d'abord jusqu'au début du morceau. Un stockage sans `StreamingMediaStorage` est encore lu en
entier.

## Lister

Les deux adaptateurs implémentent aussi `ListingMediaStorage`, qui ajoute `fileNames()` : les noms des fichiers
directement dans un dossier de clés. `FilesystemStorage` lit le répertoire sans suivre de lien symbolique,
`FlysystemStorage` demande au système de fichiers une liste à un seul niveau. La purge lit par ce moyen le dossier de la
version de chaque média, pour trouver les copies de l'original qu'une version antérieure a gardées : voir
[La purge](library.md#la-purge).

## Un stockage propre à l'application

Un service `MediaStorage` propre à l'application, aliasé à l'interface, remplace les deux adaptateurs. Implémenter aussi
`StreamingMediaStorage` est facultatif : sans cela, la médiathèque lit un fichier en entier, puis le remet comme un
flux. `NamedMediaStorage` l'est aussi : un stockage qui l'implémente écrit chaque original par `writeOriginal()`, qui
reçoit aussi le nom sous lequel le fichier a été envoyé, que sa clé ne porte plus ; `phil/upload-scan-bundle` donne ce
nom à l'antivirus et à sa quarantaine. `ListingMediaStorage` l'est aussi : sans lui, la purge n'efface aucun original
public périmé.
