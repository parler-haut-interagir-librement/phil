# Installation

```sh
composer require phil/gallery-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\GalleryBundle\PhilGalleryBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with `ext-mbstring` and `ext-sodium`, Symfony 8.2 or later, Doctrine ORM 3.8 and
phil/media-bundle, which keeps the images.

The tables `phil_gallery_album` and `phil_gallery_photo` come from the mapping the bundle adds to Doctrine: generate
their migration with `doctrine:migrations:diff`. A photo keeps its medium in a column of type `phil_media`, so that
phil/media-bundle refuses to delete a medium an album still shows.

Each integration is used only when its package is installed and its bundle enabled:

| Package | What it adds |
|---|---|
| `phil/taxonomy-bundle` | Smart albums by tag and by category: photos are tagged as resources of the kind `gallery.photo`. |
| `phil/calendar-bundle` | The contributions of the participants of an event, read from its attendances. |
| `phil/moderation-bundle` | Each contribution screened by the watched words and the sandbox of the first post; the photos in its queue, as `gallery.photo`. |
| `twig/twig` | `gallery_images()`, the images of the `Gallery` recipe of phil/ux-kit-bundle. |
| `ext-exif` | `CaptureDate`, the instant a photo was taken, read from its EXIF. |

The Stimulus controller ships in `assets/`: with Symfony UX, it registers as `phil--gallery-bundle--gallery-viewer`.
