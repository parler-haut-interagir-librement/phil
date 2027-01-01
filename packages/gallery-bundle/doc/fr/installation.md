<!-- phil-dev source-sha256=35b521edce341824fb21c9f2fc334abb0350b39676fe07ef9a2d45f2ef49cb1e -->
# Installation

```sh
composer require phil/gallery-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php` :

```php
Phil\GalleryBundle\PhilGalleryBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou plus récent avec `ext-mbstring` et `ext-sodium`, Symfony 8.2 ou plus récent, Doctrine ORM
3.8 et phil/media-bundle, qui garde les images.

Les tables `phil_gallery_album` et `phil_gallery_photo` viennent du mappage que le bundle ajoute à Doctrine : générez
leur migration avec `doctrine:migrations:diff`. Une photo garde son média dans une colonne de type `phil_media`, pour
que phil/media-bundle refuse de supprimer un média qu'un album montre encore.

Chaque intégration ne sert que si son paquet est installé et son bundle activé :

| Paquet | Ce qu'il ajoute |
|---|---|
| `phil/taxonomy-bundle` | Les albums intelligents par étiquette et par catégorie : les photos sont étiquetées comme ressources du genre `gallery.photo`. |
| `phil/calendar-bundle` | Les contributions des participants d'un événement, lus dans ses présences. |
| `phil/moderation-bundle` | Chaque contribution filtrée par les mots surveillés et le bac à sable du premier message ; les photos dans sa file, comme `gallery.photo`. |
| `twig/twig` | `gallery_images()`, les images de la recette `Gallery` de phil/ux-kit-bundle. |
| `ext-exif` | `CaptureDate`, l'instant où une photo a été prise, lu dans son EXIF. |

Le contrôleur Stimulus est livré dans `assets/` : avec Symfony UX, il s'enregistre sous
`phil--gallery-bundle--gallery-viewer`.

## Collation des clés

Sur MySQL et MariaDB, dont les collations par défaut ignorent la casse et les accents, le propriétaire d'un album, son
événement et le contributeur d'une photo prennent `utf8mb4_bin`, que `BinaryKeysListener` pose sur le mappage : `ann` ne
possède jamais les albums d'`Ann`, et l'événement `con-1` n'est pas l'événement `Con-1`. L'écouteur reste avec `enabled:
false` et `store: memory`, où les tables restent mappées. PostgreSQL et SQLite comparent déjà ces identifiants octet par
octet.

## Mise à niveau depuis 0.3.0

Jusqu'à la 0.3.1, l'effacement d'un membre laissait ouverts les liens de partage de ses albums, et effacer de nouveau le
compte ne les ferme pas. Regardez les albums touchés, puis fermez leurs liens, une seule fois ; remplacez
`former-member` par le `stand_in` de votre configuration si vous l'avez changé. Il n'y a aucune migration.

```sql
SELECT id, title, visibility FROM phil_gallery_album WHERE owner = 'former-member' AND share_hash IS NOT NULL;
UPDATE phil_gallery_album SET share_hash = NULL WHERE owner = 'former-member' AND share_hash IS NOT NULL;
```

Un éditeur qui avait partagé un de ces albums exprès le partage de nouveau, avec un nouveau lien.

## Mise à niveau depuis 0.2

Jusqu'à la 0.3, ces colonnes gardaient sur MySQL et MariaDB la collation par défaut de la connexion.
`doctrine:migrations:diff` écrit la migration qui les amène à `utf8mb4_bin` ; exécutez-la avec
`doctrine:migrations:migrate`. Elle a été essayée sur MySQL 8.4 et MariaDB 11.8. Le serveur réécrit les tables et
retient les écritures pendant ce temps : choisissez un moment calme si l'une est grande. Chaque ligne est gardée. Sur
PostgreSQL et SQLite, le diff n'a rien à écrire.

**Ce que la collation avait déjà confondu reste à réparer.** L'export d'`ann` donnait les albums et les photos d'`Ann`.
Son effacement les supprimait, ou les donnait au remplaçant : cherchez dans vos sauvegardes si un membre a perdu des
albums après l'effacement d'un autre dont l'identifiant diffère par la casse ou les accents. Aucune clé n'est unique :
la migration ne s'arrête jamais sur un doublon.
