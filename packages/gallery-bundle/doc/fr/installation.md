<!-- phil-dev source-sha256=b33560f27d680d2f3df91932b8bca1fc0a11f09232021c94418c3188878cf1a3 -->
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
