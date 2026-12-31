<!-- phil-dev source-sha256=7b52c0fdf9330cd65b5eb62048e078bcab1aff353bf77f5134e4f5a24dc3af6d -->
# La médiathèque

`MediaLibrary` est le service qu'appelle une application ; `MediaRepository` enregistre ce qu'il change.

## Téléverser

```php
$media = $library->upload($path, 'Été 2026.png', $collection);   // collection optional
```

Le type de média est lu dans le contenu du fichier, pas dans son nom ; les dimensions d'une image sont lues aussi. Le
fichier est écrit sous `originals/{id}/{version}/{stored name}`, son extension donnée par ce type
([stockage](storage.md)), et le média est enregistré. Un fichier qui ne peut pas être lu est refusé avec `InvalidMedia`,
de même qu'un chemin qui nomme un enveloppeur de flux (`http://`, `ftp://`, `phar://`, `data:`), avant que
l'enveloppeur ne soit interrogé : la médiathèque lit des fichiers du serveur, jamais un fichier tiré de son réseau.

Le nom envoyé est gardé comme nom du média, sous sa forme Unicode composée (NFC), pour que `é` soit un seul caractère
quelle que soit la façon dont il a été tapé. Il est refusé avec `InvalidMedia` quand il contient un caractère de
contrôle ou de format — un octet nul, un saut de ligne, une tabulation, une espace de largeur nulle, une marque
bidirectionnelle comme U+202E, qui affiche `invoice`, U+202E, `fdp.exe` comme `invoiceexe.pdf` — ou quand il commence
par `=`, `+`, `-` ou `@`, qu'un tableur exécute comme une formule une fois le nom listé dans un export (OWASP, injection
CSV). Un nom donné plus tard en renommant suit les mêmes règles ; un nom enregistré avant elles est relu tel quel.

Une image SVG est d'abord purifiée, quand `phil/svg-sanitizer` est installé et que `svg.purify` est actif, comme par
défaut : `SanitizingSvgPurifier` retire ce qui pourrait exécuter, charger ou intégrer quoi que ce soit (scripts,
gestionnaires d'événements, `foreignObject`, références externes, CSS que sa politique refuse), puis `SvgMinifier`
retire les commentaires, les instructions de traitement, `metadata` et les blancs entre les éléments, et arrondit les
coordonnées de `d`, `points` et `transform` à `svg.precision` décimales, 3 par défaut. Ce qui est gardé est l'image
purifiée, et sa taille la taille purifiée ; une image que le purificateur refuse en entier (mal formée, pas du SVG,
déclarant des entités, trop grande) est refusée avec `InvalidMedia`. Le texte de `text`, `tspan`, `textPath`, `title`,
`desc` et `style`, et tout ce qui est sous `xml:space="preserve"`, garde ses blancs.

Avec un format d'aperçu, chaque version d'une image matricielle reçoit aussi son aperçu minuscule : voir
[Images adaptatives](images.md#aperçus).

## Remplacer

```php
$library->replace($media, $path, 'Été 2026, recadrée.png');
```

Le média garde son identifiant : chaque page qui le montre montre donc le nouveau fichier. Sa version augmente de un et
le fichier précédent est gardé, enregistré comme `MediaVersion` ; `MediaRepository::versions($media)` les liste, la plus
récente d'abord. Les URL portent la version : les URL de l'ancien fichier cessent donc de répondre et les navigateurs
récupèrent le nouveau ; les formats rendus à partir de l'ancien fichier sont supprimés.

Le titre, le texte de remplacement, le crédit, la licence et la mention d'IA restent tels qu'ils ont été déclarés pour
le fichier précédent, et peuvent être faux pour le nouveau. `replace()` retourne ceux qui contiennent quelque chose, en
`list<DeclaredField>` : montrez-les à la personne qui remplace le fichier, pour qu'elle les relise.

```php
if ([] !== $kept = $library->replace($media, $path, 'Été 2026, recadrée.png')) {
    $this->addFlash('warning', 'Read again: '.implode(', ', array_column($kept, 'value')));
}
```

`Media::declared()` donne la même liste à tout moment.

## Décrire et attribuer une licence

```php
$media->describe('La fête', alt: 'Des gens qui dansent sous des lanternes', credit: 'Ada');
$media->license('CC-BY-4.0', AiDisclosure::Assisted);
$repository->save($media);
```

| Champ | Règle |
|---|---|
| Titre, crédit | Jusqu'à 255 caractères ; vide signifie aucun |
| Texte de remplacement | Jusqu'à 500 caractères ; vide signifie aucun |
| Licence | Un identifiant SPDX (`CC-BY-4.0`, `CC0-1.0`) ou `all-rights-reserved`, la valeur par défaut |
| Divulgation de l'IA | `None`, fait par des personnes ; `Assisted`, fait avec l'aide d'un outil génératif ; `Generated` |

La divulgation de l'IA est ce qu'on dit aux personnes qui voient le média ; la montrer est le choix de l'application.

Avec `phil/creation-disclosure` installé, un média déclare comment il a été fait par un type de source numérique de
l'IPTC, plus précis que les trois valeurs d'`AiDisclosure` :

```php
use Phil\CreationDisclosure\DigitalSourceType;

$media->disclose(DigitalSourceType::CompositeWithTrainedAlgorithmicMedia);
$media->digitalSourceType();   // 'compositeWithTrainedAlgorithmicMedia'
$media->aiDisclosure();        // AiDisclosure::Assisted
```

La divulgation de l'IA suit le type : `Generated` pour un média créé par l'IA générative, `Assisted` pour un média
retouché par elle ou qui peut contenir des éléments générés, `None` sinon. Un type retiré est déclaré comme son
remplaçant. Le code est gardé dans la colonne `digital_source_type` et donné à schema.org comme `digitalSourceType` et écrit
dans le XMP de chaque image rendue à partir du média ([métadonnées des rendus](formats.md#métadonnées-des-rendus)) ;
`license()` avec une divulgation de l'IA l'oublie.

## Collections

```php
$events = MediaCollection::create('events', 'Événements');
$repository->save($events);
$media->moveTo($events);
$repository->inCollection($events, limit: 50, offset: 0);   // newest first; null, the media in none
```

Supprimer une collection laisse ses médias hors de toute collection.

## Lire plusieurs médias

```php
$found = $repository->getMany(...$ids);   // array<string, Media>, by identifier, in the order asked
```

`MediaRepository::getMany()` lit plusieurs médias en une requête : une
galerie, les émojis image d'une page. Un identifiant demandé deux fois est lu une fois, celui qui ne nomme rien est
laissé de côté. La requête lit au plus `DoctrineMediaRepository::BATCH` identifiants, 500, et une requête de plus lit
chaque tranche de 500 au-delà, pour que le nombre de paramètres liés reste sous les limites de chaque base de données.

## Lire l'original

```php
$bytes = $library->original($media);                    // the whole file, in memory

$stream = $library->readOriginal($media);               // a readable stream at its start
$response = new StreamedResponse(static function () use ($stream): void {
    fpassthru($stream);
    fclose($stream);                                    // the caller closes it
});

$library->copyOriginalTo($media, $directory.'/input.mp4'); // to a local path, for a tool that reads files
```

`MediaLibrary::original()` lit en entier en mémoire le fichier de la version courante : très bien pour une image,
trop pour une vidéo. `MediaLibrary::readOriginal()` renvoie le fichier comme un flux PHP lisible, placé à son début,
que l'appelant ferme ; `MediaLibrary::copyOriginalTo()` le copie vers un chemin local, pour un outil comme `ffmpeg` qui
lit des fichiers, par morceaux de taille bornée, et ferme chaque flux qu'elle a ouvert, que la copie ait échoué ou non.
Un chemin qui nomme un enveloppeur de flux (`scheme://`) est refusé, le fichier au chemin est remplacé, et une copie
qui échoue est supprimée ; celle qui ne peut l'être non plus devient un avertissement, avec le média et le chemin,
dans le journal PSR-3 donné à `MediaLibrary` (le service `logger` du bundle), et c'est toujours l'échec de la copie qui
est levé. Un fichier absent est une `InvalidMedia`, comme avec `original()`.

`FilesystemStorage` et `FlysystemStorage` lisent le fichier en flux depuis l'endroit où il est gardé, par
`StreamingMediaStorage` ; un stockage propre à l'application qui n'implémente que `MediaStorage` fonctionne toujours :
il est lu en entier d'abord, puis remis comme un flux, qui passe par un fichier temporaire au-delà de 2 MiB. Voir
[Stockage](storage.md#lecture-en-flux).

## L'original servi au public

```php
$bytes = $library->publicOriginal($media);              // what /{id}/{version}/original serves
```

`/{id}/{version}/original` ne sert pas le fichier tel qu'il a été téléversé : une photo porte dans son EXIF l'endroit
où elle a été prise, le moment, l'appareil, et une miniature à elle qui peut montrer l'image d'avant le recadrage. Le
contrôleur sert plutôt `MediaLibrary::publicOriginal()`, une image épurée de ses métadonnées sans être décodée de
nouveau, si bien que pas un pixel ne change :

| Type | Retiré | Gardé |
|---|---|---|
| JPEG | `APP1` (l'EXIF avec sa position GPS et la miniature de l'IFD1, le XMP), `APP13` (IPTC), les `APP2` FlashPix et multi-image, tout autre segment d'application, les commentaires, la miniature de l'en-tête `JFIF`, avant le premier balayage comme entre les balayages, tout ce qui suit la fin de l'image (les images secondaires d'un fichier multi-image) | `JFIF` sans sa miniature, le profil ICC, le segment `Adobe`, l'image |
| PNG | `eXIf`, `tEXt`, `zTXt`, `iTXt`, `tIME`, tout bloc auxiliaire privé ou inconnu, tout ce qui suit `IEND` | les blocs critiques, la transparence, l'espace et le profil de couleur, le gamma, le fond, la taille des pixels, les images d'une animation |
| WebP | `EXIF`, `XMP `, tout bloc inconnu ; les drapeaux de `VP8X` suivent | l'image, son alpha, son animation, le profil ICC |
| AVIF | les octets des éléments `Exif` et `mime`, XMP compris, remplacés par des zéros sur place | chaque boîte et chaque décalage, l'image |
| GIF | les commentaires, toute extension d'application sauf la boucle d'une animation (`NETSCAPE2.0`, `ANIMEXTS1.0`), tout ce qui suit la fin | les images, la boucle, le texte simple |

Une photo JPEG, PNG ou WebP qui n'est pas gardée droite reçoit de nouveau une étiquette EXIF, son orientation, sans
laquelle un navigateur la montrerait couchée.

Un média qui déclare comment il a été fait garde cette seule propriété, son type de source numérique, réécrite comme
dans ses rendus (voir [Images](images.md)). Le fichier épuré est gardé à côté des formats de sa version et relu ; il est
supprimé avec eux. Ce qu'une version antérieure à 0.7 gardait, sous la clé `original-public`, est supprimé sans être lu
: il pouvait contenir les segments de métadonnées d'une image JPEG après son premier balayage. La purge efface ces
copies de chaque média, sous tout type de source pour lequel elles ont été gardées ([La purge](#la-purge)). Une image
que l'épurateur ne sait pas suivre est convertie en entier par le format `original` dans son propre type, qui ne garde
rien non plus ; une image GIF qu'il ne sait pas suivre est refusée, et son adresse répond `404`. Tout autre fichier, un
PDF compris, est servi tel quel : voyez ses pièces jointes dans l'[explorateur de
fichiers](admin.md#les-pièces-jointes-dun-pdf). `MediaLibrary::original()`, `readOriginal()` et `copyOriginalTo()`
donnent toujours le fichier tel qu'il a été téléversé, pour l'usage de l'application.

## Les photos gardées couchées

Avant 0.8.0, l'orientation d'une photo n'était pas lue : sa largeur et sa hauteur étaient celles du fichier, et elle
était rendue couchée. Après la mise à jour, lancez cette commande une fois :

```bash
bin/console phil:media:orientation --dry-run  # how many photos are to be turned
bin/console phil:media:orientation            # corrects them
```

Elle lit l'original de chaque image et, pour chacune qui n'est pas gardée droite :

- corrige la largeur et la hauteur notées, et rend de nouveau son aperçu minuscule ;
- déplace le point focal au même endroit de l'image droite, quand la photo était tournée d'un quart de tour ;
- supprime les rendus et l'original public de sa version actuelle, refaits à leur prochaine demande.

Les originaux ne changent pas. Un demi-tour, un miroir ou une photo carrée garde sa largeur et sa hauteur, et rien de
noté ne dit si son point focal a été choisi avant la correction : la commande le laisse et nomme le média, pour que vous
le regardiez. Lancée de nouveau, elle ne tourne rien deux fois et refait les rendus des mêmes photos.

Les adresses ne changent pas. Un cache partagé redemande à l'application et reçoit la photo droite, mais un navigateur
qui a déjà un rendu le garde jusqu'à un an : `MediaLibrary::replace()` avec le même fichier donne de nouvelles adresses à
un média, quand cela compte.

## Supprimer

```php
$library->delete($media);
```

Le média, ses versions, ses fichiers originaux et ses formats rendus disparaissent, puis son enregistrement, puis ce
que d'autres paquets en ont tiré et conservent eux-mêmes (les versions et la forme d'onde de `phil/audio-bundle`, par
exemple), par les services qui implémentent `DerivedFiles` ([Points d'extension](extension-points.md#derivedfiles)). Le
mettre plutôt dans la corbeille
de `phil/trash-bundle` est le choix de l'application : son gestionnaire retire l'enregistrement et laisse les fichiers
pour une restauration, et chaque URL du média (l'original, chaque format et chaque largeur, les URL qui expirent, les
versions précédentes) répond `404` dès que l'enregistrement n'est plus là, cache partagé devant l'application compris
(voir [Formats](formats.md)). Un enregistrement qui montre encore le média, dans une colonne de
type `phil_media`, décide d'abord : [Enregistrements qui montrent des médias](doctrine.md) décrit `restrict`,
`set_null` et `keep`, et `MediaLibrary::usages($media)` liste où un média est montré, colonne par colonne.

La suppression des fichiers dérivés est notée dans la table `phil_media_derived_deletion` avant que l'enregistrement
parte, et retirée une fois que chaque paquet les a supprimés. Un paquet qui échoue est signalé au journal comme un
avertissement, le média reste supprimé, les autres paquets sont sollicités quand même, et la purge réessaie : un échec,
ou un processus arrêté entre l'enregistrement et les fichiers dérivés, ne laisse aucun orphelin pour de bon. Une
`MediaLibrary` construite sans `derivedDeletions` ne note rien et lance le premier échec, une fois chaque paquet
sollicité.

## La purge

```sh
bin/console phil:media:purge              # what the schedule runs, at once
bin/console phil:media:purge --limit=50   # at most 50 deleted media retried in this run
```

`MediaPurge::purge()` fait deux choses, et rien d'autre :

- **Fichiers dérivés orphelins** : chaque suppression notée et non terminée est réessayée une fois vieille d'une heure,
  pour laisser en paix une suppression en cours, puis une heure après chaque essai manqué, la moins récemment essayée
  d'abord, 500 au plus par passage. Un média toujours là, dont la suppression s'est arrêtée avant que son
  enregistrement parte, retire sa suppression et garde ses fichiers.
- **Originaux publics périmés** : les copies de l'original gardées pour le public avant 0.7, `original-public` et
  `original-public-<hash>`, sont effacées de la version actuelle de chaque média, quel que soit le type de source pour
  lequel elles ont été gardées. Les autres fichiers du dossier, dont `original-stripped`, restent. Il lui faut un
  stockage qui nomme ses fichiers (`ListingMediaStorage`), comme les deux adaptateurs du bundle ; un autre stockage
  n'en efface aucun, et le dit au journal.

Relancée, elle ne trouve plus rien. La commande répond `1` tant qu'il reste une suppression, essayée ou non dans ce
passage, et dit combien, et quand la plus ancienne a été demandée. Une suppression demandée depuis moins d'une heure et
jamais essayée est en cours, et n'est pas comptée. Avec
Symfony Scheduler et Messenger installés, le bundle ajoute l'horaire `phil_media`, qui envoie `PurgeMedia` une fois
par jour à 3 h 30 UTC ; un *worker* le consomme :

```sh
bin/console messenger:consume scheduler_phil_media
```

```yaml
phil_media:
    purge:
        schedule: { enabled: true, every: '1 day', time: '03:30' }   # false: the command alone, from a cron job
```

## Renommer et déplacer

```php
$media->rename('Été 2026, recadrée.png');   // the name shown and saved; the file and its key stay
$media->moveTo($collection);               // or null, outside every collection
$repository->save($media);
```

`MediaRepository::collections()` liste chaque collection par nom. L'[explorateur de fichiers](admin.md) fait la même
chose depuis une page.
