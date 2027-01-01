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

## Collation of the keys

On MySQL and MariaDB, whose default collations fold case and accents, the owner of an album, its event and the
contributor of a photo take `utf8mb4_bin`, set on the mapping by `BinaryKeysListener`: `ann` never owns the albums of
`Ann`, and the event `con-1` is not the event `Con-1`. The listener stays with `enabled: false` and `store: memory`,
where the tables stay mapped. PostgreSQL and SQLite compare these identifiers byte by byte already.

## Upgrading from 0.3.0

Until 0.3.1, the erasure of a member left the share links of their albums open, and erasing the account again does not
close them. Look at the albums concerned, then close their links, once; replace `former-member` by the `stand_in` of
your configuration if you changed it. There is no migration.

```sql
SELECT id, title, visibility FROM phil_gallery_album WHERE owner = 'former-member' AND share_hash IS NOT NULL;
UPDATE phil_gallery_album SET share_hash = NULL WHERE owner = 'former-member' AND share_hash IS NOT NULL;
```

An editor who had shared one of these albums on purpose shares it again, under a new link.

## Upgrading from 0.2

Until 0.3, these columns kept the default collation of the connection on MySQL and MariaDB. `doctrine:migrations:diff`
writes the migration that brings them to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`. It was tried on MySQL
8.4 and MariaDB 11.8. The server rewrites the tables and holds the writes meanwhile: choose a quiet moment for a large
one. Every row is kept. On PostgreSQL and SQLite the diff has nothing to write.

**What the collation had already confused stays to be repaired.** The export of `ann` gave the albums and the photos of
`Ann`. Her erasure deleted them, or gave them to the stand-in: look in your backups when a member lost albums after the
erasure of another whose identifier differs by case or accents. No key is unique, so that the migration never stops on a
duplicate.
