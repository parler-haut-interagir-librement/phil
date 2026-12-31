<!-- phil-dev source-sha256=86e7bb63c736ce4bb19b3a5f16ff9f7abfe7632a8d95a83dae5934eb22e44eaf -->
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
peut être écrit, ou une clé qui ne peut être effacée, est une `MediaStorageFailed` qui porte l'`IOException` de
`symfony/filesystem` comme exception précédente, et un fichier présent mais illisible aussi.

## Flysystem

Avec `filesystem`, les fichiers sont plutôt gardés sur un système de fichiers Flysystem, par `FlysystemStorage` : le
service nommé doit être un `League\Flysystem\FilesystemOperator`. Les mêmes clés sont refusées, et un échec du système
de fichiers est une `MediaStorageFailed` qui porte l'exception de Flysystem comme exception précédente.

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

## Un site d'essai sur une copie de la base publique

Ne donnez jamais le même stockage à deux sites : supprimer ou remplacer un média sur un site d'essai efface les fichiers
du site public, dont sa copie de la base porte les identifiants. Un site d'essai garde son propre `storage_dir` et lit
les originaux publics par `read_only`, un répertoire ou le service d'un système de fichiers Flysystem :

```yaml
phil_media:
    storage_dir: '%kernel.project_dir%/var/media'
    read_only:
        storage_dir: /srv/public/var/media   # or filesystem: public.storage
```

`OverlayMediaStorage` cherche un original dans le stockage du site, puis dans l'autre, et n'y écrit ni n'y efface jamais
rien ; une image rendue n'est jamais lue chez l'autre site, mais refaite. Donnez aussi au site d'essai un accès en
lecture seule à ce stockage. Videz son propre stockage chaque fois que vous recopiez la base publique : un fichier gardé
là passe avant le fichier public. Les fichiers des autres paquets, comme les versions audio de `phil/audio-bundle`, ne
sont pas lus chez le site public : le site d'essai les refait.

## Pannes

`MediaStorageFailed` est une panne du stockage, à réessayer plus tard : `MediaController` répond `503` avec
`Retry-After: 60`, qu'aucun cache ne garde. Votre propre stockage la lance pour une panne, et ne rend `null` que pour un
fichier absent. Un montage réseau disparu ressemble à un fichier absent, et répond encore `404`.

## Lecture en flux

Les deux adaptateurs implémentent aussi `StreamingMediaStorage`, qui ajoute `readStream()` : le fichier comme un flux
lisible, ou `null` s'il n'y en a pas. `FilesystemStorage` ouvre le fichier sur le disque, `FlysystemStorage` demande son
`readStream()` au système de fichiers : un fichier dans un seau S3 est donc lu à mesure qu'il arrive.
`MediaLibrary::readOriginal()` et `MediaLibrary::copyOriginalTo()` lisent par ce moyen, et la mémoire qu'utilise un
*worker* reste constante, quelle que soit la taille du fichier : voir [La médiathèque](library.md#lire-loriginal).

`MediaController` sert de la même façon l'audio, la vidéo, les PDF et les autres fichiers. Un stockage qui ne sait pas
se déplacer, comme S3, lit d'abord jusqu'au début du morceau. Un stockage sans `StreamingMediaStorage` est encore lu en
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
