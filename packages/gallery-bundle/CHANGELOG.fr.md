<!-- phil-dev source-sha256=3df65d37b08b4900799b136d8fb9d8b168adeb71532f2109c70df14ba31487be -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/gallery-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.1-alpha.

**À la mise à niveau** : fermez une fois les liens laissés ouverts par les comptes déjà effacés. Voir [Mise à niveau
depuis 0.3.0](doc/fr/installation.md#mise-à-niveau-depuis-030). Il n'y a aucune migration.

### Sécurité

- L'effacement d'un membre révoque les liens de partage de ses albums : un album privé cédé au remplaçant restait ouvert
  à qui avait son lien.

### Modifié

- Les exigences de développement acceptent `phil/calendar-bundle` 0.6, la version mineure qu'ouvre sa branche
  principale, en plus de 0.5.
- Accepte `phil/media-bundle` 0.9, la version mineure qu'ouvre sa branche principale, ainsi que 0.8.

### Corrigé

- L'export d'un membre donne le texte de remplacement affiché avec chaque photo, celui de son média quand elle n'en a
  pas : il était vide.
- Une photo sans décalage, prise dans l'heure que le changement d'heure répète, est datée de la première des deux dans
  tous les fuseaux : à Paris ou à Londres, c'était la seconde. Les dates déjà gardées ne changent pas.

## 0.3.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne. Voir [Mise à niveau depuis
0.2](doc/fr/installation.md#mise-à-niveau-depuis-02). Sur PostgreSQL, il n'y a rien à exécuter.

### Sécurité

- Sur MySQL et MariaDB, l'export d'`ann` ne donne plus les albums et les photos d'`Ann`, son effacement ne les supprime
  plus, et la page de l'événement `con-1` ne montre plus les albums de `Con-1` : ces colonnes ne fixaient aucune
  collation, si bien qu'elles ignoraient la casse et les accents. `BinaryKeysListener` leur donne `utf8mb4_bin`.
- Refuse `phil/moderation-bundle` avant la 0.6.0-alpha quand il est installé, où MySQL faisait sortir un membre du bac à
  sable avec un autre ; les versions antérieures ne sont plus acceptées.
- Refuse `phil/calendar-bundle` avant la 0.5.0-alpha quand il est installé, où MySQL laissait un membre lire et effacer
  le calendrier d'un autre ; les versions antérieures ne sont plus acceptées.

## 0.2.0-alpha - 2026-12-26

### Ajouté

- Quand `phil/privacy-bundle` 0.6.4 ou plus récent est installé, `GalleryPrivacy` se joint aux demandes d'une personne :
  l'export de ses albums et des photos qu'elle a ajoutées, et leur effacement. `GalleryMaintenance::export()` donne les
  mêmes données à une application qui ne l'a pas.

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

### Sécurité

- Exige `phil/media-bundle` 0.8.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.2-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/calendar-bundle` 0.4, la version mineure qui sort avec lui, et aucune
  plus ancienne.
- Les dépendances de développement prennent `phil/moderation-bundle` 0.5, la version mineure qui sort avec lui, et
  aucune plus ancienne.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.
- Exige `phil/media-bundle` 0.7.1-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.1-alpha - 2026-12-16

### Modifié

- Les dépendances acceptent `phil/media-bundle` 0.6, la version mineure qu'ouvre sa branche principale, en plus de
  la 0.5.
- Les dépendances de développement prennent `phil/calendar-bundle` 0.3, la version mineure publiée le 2026-12-15, et
  aucune plus ancienne.

### Sécurité

- Exige `phil/media-bundle` 0.6.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.0-alpha - 2026-12-11

### Ajouté

- `Album` : son titre et sa description, son propriétaire, sa visibilité (`public`, `members`, `private`), l'événement
  du calendrier qu'il montre, qui y ajoute (`closed`, `members`, `participants`), sa règle intelligente, sa couverture,
  et son secret de partage, gardé comme son SHA-256.
- `Photo` : un média de phil/media-bundle à une place dans son album, gardé dans une colonne de type `phil_media` ; sa
  légende, son texte de remplacement, l'instant de sa prise, son contributeur et son statut (`pending`, `published`,
  `hidden`). Rien n'est montré sans texte de remplacement, celui de la photo ou celui de son média.
- `SmartRule` : les étiquettes qu'a chaque photo, les catégories dont elle est dans l'une, et une période, bornes
  comprises.
- `Galleries` : albums créés, révisés, restreints, liés à un événement, ouverts aux contributions, rendus intelligents
  et retirés ; photos ajoutées, décrites, déplacées, approuvées, masquées et retirées ; la couverture ; un lien de
  partage de 256 bits aléatoires, montré une seule fois, qu'un nouveau révoque.
- `Contributions` : les photos de tout membre qui voit un album, ou des participants de son événement, chacune retenue
  pour approbation ; au plus `max_pending` en attente par membre et par album.
- `GalleryPages` : les albums listés à un visiteur, ceux d'un événement, les photos d'un album, par son lien de partage
  aussi, et les contributions en attente ; un album intelligent ne puise que dans les albums ordinaires que le visiteur
  verrait listés.
- `AlbumPage` et `PhotoView`.
- `CaptureDate` : l'instant où une photo a été prise, tiré de `DateTimeOriginal` et `OffsetTimeOriginal` de son EXIF.
- `GalleryMaintenance` : l'effacement d'un compte ; contributions en attente retirées, autres anonymisées, albums au
  remplaçant.
- `GalleryRepository`, avec `DoctrineGalleryRepository` et `InMemoryGalleryRepository`.
- `GalleryPolicy` et `ConfiguredGalleryPolicy` ; `EventParticipants` et `CalendarEventParticipants`, tirés des présences
  de phil/calendar-bundle ; `PhotoTerms` et `TaxonomyPhotoTerms`, de phil/taxonomy-bundle ; `ContributionScreen` et
  `ModeratedContributions`, avec `GalleryModerationTarget`, pour phil/moderation-bundle.
- `gallery_images()`, les images de la recette `Gallery` de phil/ux-kit.
- Le contrôleur Stimulus `gallery-viewer` : les flèches, Début, Fin et un glissement passent d'une photo agrandie à la
  suivante, dans l'ordre de lecture, et l'annonceur dit quelle photo est montrée ; tests sous Node.
- `GalleryException`, `InvalidGallery`, `AlbumNotFound`, `PhotoNotFound`, `AccessDenied` et `ContributionRefused`.
- La configuration `store`, `entity_manager`, `policy`, `editors`, `members_create_albums`, `max_photos`,
  `max_pending`, `participants`, `calendar_member_kind`, `moderation` et `stand_in`.
- La cible de fuzz `gallery-smart-rule`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
