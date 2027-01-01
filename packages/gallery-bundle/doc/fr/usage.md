<!-- phil-dev source-sha256=cd2f71f426b783b89aaceab3748ab3b2bb1366bcc69db580c68f6cfee928eb62 -->
# Utilisation

Les services publics du bundle sont `Galleries`, ce que font les éditeurs ; `Contributions`, ce qu'ajoutent les
membres ; `GalleryPages`, ce que lit un visiteur ; et `GalleryMaintenance`, l'effacement d'un compte. Un membre est
nommé par l'identifiant stable que lui donne l'application ; `null` est un visiteur anonyme.

## Albums

```php
use Phil\GalleryBundle\Domain\ContributionPolicy;
use Phil\GalleryBundle\Domain\Visibility;

$album = $galleries->create($editor, 'Summer camp', 'Seven days at the lake', Visibility::Members);
$galleries->revise($album->id(), $editor, 'Summer camp 2026', null);
$galleries->restrict($album->id(), $editor, Visibility::Public);
$galleries->showEvent($album->id(), $editor, $eventId);
$galleries->acceptContributions($album->id(), $editor, ContributionPolicy::Participants);
```

Un nouvel album est `private` sauf indication contraire. Un album que le membre ne voit pas est introuvable
(`AlbumNotFound`), pour que son existence ne soit dite à personne ; un album qu'il voit sans le modifier est refusé
(`AccessDenied`). Sans événement, un album ne prend plus les photos de ses participants.

## Photos

```php
$photo = $galleries->add($album->id(), $editor, $mediaId, 'The lake at dawn', 'A canoe on a still lake', $takenAt);
$galleries->describe($photo->id(), $editor, 'Day one', null, $takenAt);
$galleries->move($photo->id(), $editor, 0);
$galleries->cover($album->id(), $editor, $photo->id());
$galleries->hide($photo->id(), $editor);
$galleries->approve($photo->id(), $editor);
$galleries->removePhoto($photo->id(), $editor);
```

Une photo est une image de la médiathèque, à la fin de son album ; `move()` la place parmi toutes les photos de
l'album, comptées à partir de 0. Une photo n'est montrée qu'avec un texte de remplacement, le sien ou celui de son
média, et en garde un tant qu'elle est montrée ou masquée : `InvalidGallery` le dit. La couverture est une des photos
montrées ; masquer ou retirer celle-ci laisse l'album sans couverture. Retirer une photo ou un album laisse ses médias
dans la médiathèque.

### L'instant où une photo a été prise

phil/media-bundle sert les images dépouillées de leur EXIF : lisez l'instant dans l'original avant sa publication.

```php
use Phil\GalleryBundle\Application\CaptureDate;

$takenAt = CaptureDate::of($uploadedFile->getPathname(), new DateTimeZone('America/Toronto'));
```

`DateTimeOriginal` est lu dans le décalage de `OffsetTimeOriginal` quand l'appareil en a écrit un, sinon dans le fuseau
donné ; une date laissée vide ou à zéro n'en est pas une, pas plus que toute date sans `ext-exif`. Sans décalage, une
heure que l'horloge montre deux fois, quand elle recule, est la première des deux.

## Albums intelligents

```php
use Phil\GalleryBundle\Domain\ValueObject\SmartRule;

$galleries->gather($album->id(), $editor, SmartRule::of(tags: [$sunset], takenFrom: new DateTimeImmutable('2026-06-01')));
```

Un album intelligent rassemble les photos montrées des albums ordinaires que son visiteur verrait listés, jamais d'un
album privé : celles qui ont chaque étiquette, sont dans une des catégories ou sous l'une d'elles, et ont été prises
pendant la période, bornes comprises ; les plus anciennes d'abord, celles sans date à la fin. Seul un album vide
devient intelligent, et il ne prend pas de contributions ; `gather(…, null)` le rend ordinaire. Étiquettes et
catégories demandent phil/taxonomy-bundle : les photos sont étiquetées comme ressources du genre `gallery.photo`. Les
10 000 premières photos que nomment les termes sont rassemblées.

## Contributions

```php
$photo = $contributions->submit($album->id(), $member, $mediaId, 'Our tent', 'A green tent under pines');
```

Un album prend les photos de tout membre qui le voit (`ContributionPolicy::Members`), ou des participants de son
événement (`Participants`), jamais de personne quand il est `Closed`. Chacune attend l'`approve()` d'un éditeur ; un
membre en a au plus `max_pending` en attente dans un même album, et les refus lèvent `ContributionRefused`. Une
contribution peut manquer de texte de remplacement : un éditeur lui en donne un avant de la montrer.

Avec phil/moderation-bundle, chaque contribution est un nouveau contenu du type `gallery.photo` : les mots surveillés
lisent sa légende, le bac à sable du premier message la retient dans la file, et une contribution bloquée est retirée
et refusée. La décision d'un modérateur s'applique ensuite : `approve` et `restore` montrent la photo — celle sans texte
de remplacement reste en attente —, `hide` la masque, `remove` la retire.

## Liens de partage

```php
$secret = $galleries->share($album->id(), $editor);
$page = $pages->album($album->id(), null, $secret);
$galleries->unshare($album->id(), $editor);
```

Le secret, rendu une seule fois par `share()`, porte 256 bits aléatoires ; seul son SHA-256 est gardé, et un nouveau
secret révoque l'ancien lien. Un album intelligent partagé montre ce qu'il montrerait à un visiteur anonyme.

## Pages

```php
$albums = $pages->albums($viewer, 50, 0);
$ofEvent = $pages->ofEvent($eventId, $viewer);
$page = $pages->album($albumId, $viewer, $secret, 50, 0);
$waiting = $pages->pending($albumId, $editor);
```

Une `AlbumPage` tient l'album, ses `PhotoView` — chaque photo avec son média et le texte lu à sa place —, le total et
les bornes de la page ; une photo dont le média a disparu est laissée de côté. Une liste rend de 1 à 200 lignes.

```twig
<div data-controller="phil--gallery-bundle--gallery-viewer"
     data-phil--gallery-bundle--gallery-viewer-position-text-value="{{ 'gallery.position'|trans }}">
    <twig:Gallery id="album" label="{{ page.album.title }}" :lightbox="true" :images="gallery_images(page, 'thumbnail', 640)" />
    <p data-phil--gallery-bundle--gallery-viewer-target="announcer" class="visually-hidden" aria-live="polite"></p>
</div>
```

`gallery_images(page, format, width)` donne chaque photo comme la prend la recette `Gallery` de phil/ux-kit-bundle :
l'URL signée de sa vignette dans un format de phil/media-bundle, son texte de remplacement, sa taille, sa légende, son
crédit et sa licence, et l'original comme image de sa visionneuse. Pendant qu'une photo est agrandie, la visionneuse
passe à la suivante par les flèches — inversées dans une page de droite à gauche —, Début et Fin, ou un glissement en
travers, s'arrête à chaque bout, et l'annonceur dit `Photo {position} of {total}`. La touche d'échappement et le bouton
de fermeture ferment toujours la boîte de dialogue, et le focus revient à la vignette de la dernière photo montrée.

## Export et effacement

```php
$maintenance->export($member);
$maintenance->forgetMember($member);
```

L'export contient les albums du membre et les photos qu'il a ajoutées. Le texte de remplacement d'une photo est celui que
montre sa page.

L'effacement retire ses contributions encore en attente ; celles montrées ou masquées oublient qui les a ajoutées, et ses
albums vont au `stand_in`. Les liens de partage de ces albums sont révoqués ; un éditeur peut les partager de nouveau.

Quand phil/privacy-bundle est installé, `GalleryPrivacy` fait les deux dans les demandes d'accès et d'effacement d'une
personne, comme module `gallery`, sans rien configurer. L'image elle-même relève de phil/media-bundle : l'export la
nomme par son identifiant, et retirer une photo laisse son fichier dans la médiathèque.
