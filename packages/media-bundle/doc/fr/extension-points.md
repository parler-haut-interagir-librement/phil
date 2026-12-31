<!-- phil-dev source-sha256=cceb5151b19736acd88e5b372ae6da3a67012af563890ba525334fcd22e2c5eb -->
# Points d'extension

Ce qu'une application implémente, remplace, configure ou redéfinit. Chaque port est un alias que remplace un service
propre à l'application, aliasé à l'interface.

## Ports

### `MediaStorage`

`Phil\MediaBundle\Application\MediaStorage` : l'endroit où les fichiers sont gardés, par clé :
`originals/{id}/{version}/{name}`, `formats/{id}/…`. `FilesystemStorage` sur `storage_dir`, ou `FlysystemStorage` sur
le service `filesystem`. Voir [Stockage](storage.md).

| Méthode | Contrat |
|---|---|
| `write(string $key, string $contents): void` | Garde le fichier sous la clé, en remplaçant celui qui s'y trouve |
| `read(string $key): ?string` | Son contenu, ou `null` s'il n'y en a pas |
| `deletePrefix(string $prefix): void` | Supprime chaque fichier dont la clé commence ainsi |

### `StreamingMediaStorage`

`Phil\MediaBundle\Application\Contract\StreamingMediaStorage` : facultatif, étend `MediaStorage` : un stockage qui lit un
fichier comme un flux. Les deux adaptateurs l'implémentent ; un stockage qui ne l'implémente pas est lu en entier par
`MediaLibrary::readOriginal()` et `MediaLibrary::copyOriginalTo()`. Voir [Stockage](storage.md#lecture-en-flux).

| Méthode | Contrat |
|---|---|
| `readStream(string $key): resource\|null` | Le fichier comme un flux lisible, à son début, ou `null` s'il n'y en a pas ; l'appelant le ferme. Une clé refusée est une `InvalidMedia`, une panne du stockage une `MediaStorageFailed` |

### `NamedMediaStorage`

`Phil\MediaBundle\Application\Contract\NamedMediaStorage` : facultatif, étend `MediaStorage` : un stockage à qui l'on
donne le nom sous lequel chaque original a été envoyé, que sa clé ne porte plus depuis qu'elle prend l'extension du type
détecté. `MediaLibrary::upload()` et `replace()` y écrivent un original ; un stockage qui ne l'implémente pas reçoit
`write()`. `ScanningMediaStorage` de `phil/upload-scan-bundle` l'implémente. Voir [Stockage](storage.md).

| Méthode | Contrat |
|---|---|
| `writeOriginal(string $key, string $contents, string $filename): void` | Garde l'original sous la clé ; `$filename` est le nom sous lequel il a été envoyé, tel que le média le garde. Un fichier refusé est une `InvalidMedia`, une panne du stockage une `MediaStorageFailed` |

### `ImageProcessor`

`Phil\MediaBundle\Application\ImageProcessor` : dessine un format. `GdImageProcessor` dessine avec GD et confie le WebP
et l'AVIF à `cwebp` et `avifenc` quand ils sont installés. Voir [Formats et URL](formats.md#le-rendu).

| Méthode | Contrat |
|---|---|
| `render(string $image, ImageFormat $format, array $focalPoint, string $type): string` | Les octets de l'image dessinés au format autour du point focal (de 0 à 1 en largeur et en hauteur), en `webp`, `avif`, `jpeg` ou `png` |

Un traitement d'images propre à l'application borne ce qu'il décode, comme `GdImageProcessor` refuse une image plus
grande que `max_pixels` avant de la décoder : les fichiers viennent de téléversements. `VipsImageProcessor` est
l'autre adaptateur, choisi par `processor`.

### `DeclaredSourceType`

`Phil\MediaBundle\Application\Contract\DeclaredSourceType` : comment un média déclare comment il a été fait, écrit dans
le XMP de ses rendus. `CreationDisclosureSourceType`, câblé quand `phil/creation-disclosure` est installé, lit le type
que `Media::disclose()` a gardé. Sans service derrière le port, les rendus ne portent aucune métadonnée. Voir
[Métadonnées des rendus](formats.md#métadonnées-des-rendus).

| Méthode | Contrat |
|---|---|
| `uriOf(Media $media): ?string` | L'adresse d'un type de source numérique de l'IPTC, `http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia`, ou `null` quand le média n'en déclare aucun. Une adresse hors du vocabulaire donne une `InvalidMedia` au rendu |

Un service propre à l'application déclare des types d'ailleurs — une table à elle, le système génératif qui a fait
l'image — ; son résultat nomme la clé du rendu, il répond donc la même chose pour le même média.

### `DeclaredDataMining`

`Phil\MediaBundle\Application\Contract\DeclaredDataMining` : si la fouille de textes et de données d'un média est
réservée, écrit dans le XMP de ses rendus à côté de son type de source. Le bundle ne câble aucun adaptateur :
l'application fait de l'interface un alias d'un service à elle, que le bundle passe alors à `MediaLibrary` comme
argument `dataMining`. Sans lui, les rendus ne portent aucune réserve. Voir
[Fouille de données](formats.md#fouille-de-données).

| Méthode | Contrat |
|---|---|
| `uriOf(Media $media): ?string` | L'adresse d'un terme du vocabulaire PLUS, `http://ns.useplus.org/ldf/vocab/DMI-PROHIBITED-AIMLTRAINING`, ou `null` quand le média n'en déclare aucun. Une adresse hors du vocabulaire donne une `InvalidMedia` au rendu |
| `constraintsOf(Media $media): ?string` | Les autres contraintes, en mots, ou `null` ; lues seulement avec un terme. Plus de 4 000 caractères, ou un texte qui n'est pas de l'UTF-8, donne une `InvalidMedia` au rendu |

`DataMiningReservations::of()` de `phil/licensing-bundle` donne la réserve d'une œuvre, sinon celle du site ; son
`DataMining::uri()` et ses `constraints` répondent aux deux méthodes. Comme pour les types de source, le résultat nomme
la clé du rendu.

### `DerivedFiles`

`Phil\MediaBundle\Application\Contract\DerivedFiles` : les fichiers qu'un autre paquet tire d'un média et conserve
lui-même. `MediaLibrary::delete()` appelle chaque service étiqueté `phil_media.derived_files` (autoconfiguré depuis
l'interface) après avoir retiré l'enregistrement du média. `MediaRenditions` de `phil/audio-bundle` supprime les
versions et la forme d'onde d'un fichier audio. Voir [Supprimer](library.md#supprimer).

| Méthode | Contrat |
|---|---|
| `deleteFor(string $mediaId): void` | Supprime ce qui est conservé pour le média ; rien de conservé n'est pas une erreur |

Une tâche qui enregistre un tel fichier pendant que le média est supprimé demande, une fois l'enregistrement fait, si
le média est toujours là, et supprime ce qu'elle a enregistré quand il ne l'est plus : l'enregistrement du média part le
premier, si bien que les fichiers ne lui survivent jamais. Un `deleteFor()` qui lance une exception est réessayé par
la purge, une heure plus tard au moins : il doit rester sans effet néfaste quand il est rappelé.

### `DerivedFilesDeletionRepository`

`Phil\MediaBundle\Domain\Repository\DerivedFilesDeletionRepository` : les suppressions de fichiers dérivés encore
dues, par média. `DoctrineDerivedFilesDeletionRepository` les garde dans la table `phil_media_derived_deletion`. Voir
[La purge](library.md#la-purge).

| Méthode | Contrat |
|---|---|
| `request(string $mediaId, DateTimeImmutable $at): void` | Due depuis `$at` ; notée de nouveau, elle recommence |
| `failed(string $mediaId, DateTimeImmutable $at, string $failure): void` | Un essai manqué, sa cause coupée à 255 caractères ; une suppression non notée ne fait rien |
| `done(string $mediaId): void` | Retirée ; une suppression non notée ne fait rien |
| `due(DateTimeImmutable $before, int $limit): list<DerivedFilesDeletion>` | Au plus `$limit` suppressions essayées pour la dernière fois avant `$before`, la moins récemment essayée d'abord |
| `left(DateTimeImmutable $before): array{int, ?DateTimeImmutable}` | Combien restent à faire, celles qui ont échoué au moins une fois ou dont le dernier essai précède `$before`, et quand la plus ancienne a été demandée, ou `null` |

### `ListingMediaStorage`

`Phil\MediaBundle\Application\Contract\ListingMediaStorage` : facultatif, étend `MediaStorage` : un stockage qui nomme
les fichiers d'un dossier. Les deux adaptateurs l'implémentent ; sans lui, `MediaPurge` n'efface aucun original public
périmé.

| Méthode | Contrat |
|---|---|
| `fileNames(string $folder): list<string>` | Les noms des fichiers directement dans le dossier, dans aucun ordre ; aucun pour un dossier qui n'existe pas. Un lien symbolique de `FilesystemStorage` n'est pas suivi. Une clé refusée est une `InvalidMedia`, une panne du stockage une `MediaStorageFailed` |

### `SvgPurifier`

`Phil\MediaBundle\Application\Contract\SvgPurifier` : purifie une image SVG avant qu'elle soit gardée.
`SanitizingSvgPurifier`, branché quand `phil/svg-sanitizer` est installé, purifie puis allège.

| Méthode | Contrat |
|---|---|
| `purify(string $svg): string` | L'image à garder ; `InvalidMedia` quand elle est refusée en entier |

### `MediaReferences`

`Phil\MediaBundle\Application\MediaReferences` : quels enregistrements montrent un média, demandé avant une
suppression. `DoctrineMediaReferences` lit chaque colonne `phil_media` des entités mappées ; `NoMediaReferences` sert
sans Doctrine. Voir [Enregistrements qui montrent des médias](doctrine.md#ce-que-fait-une-suppression).

| Méthode | Contrat |
|---|---|
| `of(MediaId $id): list<MediaReference>` | Les colonnes qui contiennent le média, chacune avec son nombre d'enregistrements et son comportement |
| `detach(MediaId $id, MediaReference $reference): void` | Vide cette colonne dans chaque enregistrement qui contient le média |

### `MediaRepository`

`Phil\MediaBundle\Domain\Repository\MediaRepository` : les médias, les versions et les collections, un alias public de
`DoctrineMediaRepository`. Le dépôt propre à une application implémente chaque méthode, `getMany()` comprise.

| Méthode | Contrat |
|---|---|
| `getMany(string ...$ids): array<string, Media>` | Les médias trouvés, par identifiant, dans l'ordre demandé ; chacun lu une fois, les inconnus laissés de côté |

### `Transformer`

`Phil\MediaBundle\Application\Transform\Transformer` : une transformation d'un format, sous forme de `Step` : une partie
de l'image copiée, mise à l'échelle, dans une partie d'un nouveau canevas. La configuration nomme les types fournis
(`thumbnail`, `crop`, `resize`, `widen`, `heighten`, `expand`) ; en PHP, `ImageFormat::transforming()` prend n'importe
quel `Transformer`.

| Méthode | Contrat |
|---|---|
| `step(Geometry $image): Step` | L'étape qui dessine l'image telle que l'a laissée la transformation précédente |
| `definition(): array` | Ce qu'elle est, telle que configurée : `['type' => 'crop', 'width' => 300, …]` |

## Configuration

| Option | Ce qu'elle étend |
|---|---|
| `formats`, `original` | Les variations des images, leurs transformations, leur qualité et leurs largeurs |
| `storage_dir`, `filesystem` | L'endroit où les fichiers sont gardés |
| `secret`, `url_ttl` | Les URL signées |
| `max_file_bytes` | Le plus gros fichier accepté, `admin.max_upload_bytes` par défaut |
| `max_pixels` | La plus grande image décodée |
| `encoders` | Les encodeurs WebP et AVIF |
| `processor`, `vips_binary` | GD ou libvips |
| `placeholder` | Les aperçus minuscules : actifs ou non, leur boîte et leur qualité |
| `svg` | La purification des SVG, active ou non, et la précision des coordonnées |
| `delete_behaviour` | Ce que fait une suppression aux enregistrements qui montrent un média, par colonne |
| `purge` | L'horaire de la purge : actif ou non, sa période et son heure UTC |
| `admin` | La mise en page de l'explorateur de fichiers, la taille de page, le plus gros téléversement et l'attribut d'accès |

Voir [Installation](installation.md).

## Gabarits, formulaires et composants

| Point | Comment |
|---|---|
| Images adaptatives | Les composants `Img` et `Picture`, leur `priority`, leur aperçu et son contrôleur Stimulus `placeholder` ; voir [Images adaptatives](images.md) |
| Contenu d'usager | La politique de `phil/browser-security-bundle`, configurée là ; voir [Formats et URL](formats.md#sous-la-politique-contenu-dusager) |
| L'explorateur de fichiers | Son `layout` hors d'un tableau de bord, un gabarit de l'application avec un bloc `content` ; les gabarits du bundle redéfinis dans `templates/bundles/PhilMediaBundle/` ; voir [L'explorateur de fichiers](admin.md) |
| Le champ de sélection | `MediaPickerType` et sa `collection` ; son thème `@PhilMedia/form/media_picker.html.twig` ; ce qui peut être choisi limité par `MediaFile` |
| EasyAdmin | Le champ de média et son configurateur, l'explorateur greffé sur les tableaux de bord et son lien de menu `MediaAdmin::menuItem()` ; voir [EasyAdmin](easyadmin.md) |
