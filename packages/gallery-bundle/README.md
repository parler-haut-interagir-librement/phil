# phil/gallery-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/gallery-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/gallery-bundle)

**Photo galleries on the media library: albums, smart albums, event albums, share links, moderated contributions.**

phil/gallery-bundle is a Symfony bundle.

An album holds photos of the media library of phil/media-bundle, in the order its editors give them, each with its
caption and the instant it was taken. A smart album holds none of its own: its rule gathers the photos given every one
of its tags, in one of its categories, or taken within its period, from the albums its viewer would see listed. An
album may show an event of phil/calendar-bundle, and take the photos of its participants.

Each album says who sees it: anyone, the signed-in members, or its editors alone; a share link opens it to whoever
holds its secret, and a new link revokes the old one. Members add photos to an album open to them; each waits for an
editor's approval, or the moderation queue of phil/moderation-bundle, before it is shown. Nothing is shown without an
alternative text, the photo's or its medium's. The media library already serves every image stripped of its EXIF and
its position.

The photos of a page are the `images` of the `Gallery` recipe of phil/ux-kit-bundle; its Stimulus controller turns from
one enlarged photo to the next by the arrow keys and by a swipe, and says which photo is shown.

## Status

| Part | State |
|---|---|
| `Album` and `Photo`: visibility, event, contributions, smart rule, cover, share secret; order, caption, alternative text, capture instant | Implemented and tested |
| `Galleries`: what the editors do, from creating an album to removing it | Implemented and tested |
| `Contributions`: the photos of the members or of an event's participants, held for approval, with a bound per member | Implemented and tested |
| `GalleryPages`: the albums listed, those of an event, one album's photos, by its share link too, and what waits for the editors | Implemented and tested |
| Smart albums by tag and category of phil/taxonomy-bundle, and by capture date | Implemented and tested |
| The participants of an event from the attendances of phil/calendar-bundle | Implemented and tested |
| Contributions screened by phil/moderation-bundle, and the photos in its queue | Implemented and tested |
| `CaptureDate`: the instant a photo was taken, from its EXIF | Implemented and tested |
| `GalleryMaintenance`: the export and the erasure of an account, joined to the requests of `phil/privacy-bundle` | Implemented and tested |
| Albums and photos kept by Doctrine, or in memory | Implemented and tested |
| `gallery_images()` and the Stimulus controller of the viewer | Implemented and tested |
| Share links of phil/share-links, once that package leaves its skeleton | Planned |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, and the packages each integration needs. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Usage](doc/usage.md) | Albums, photos, smart albums, contributions, share links, and the page of an album. |
| [Extension points](doc/extension-points.md) | The services to replace, the tags to add to, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, its fuzz target and its mutation bar. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\GalleryBundle\PhilGalleryBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_gallery.yaml
phil_gallery:
    editors: [photo-team]
```

```php
use Phil\GalleryBundle\Application\Galleries;
use Phil\GalleryBundle\Domain\Visibility;

$album = $galleries->create('photo-team', 'Summer camp', null, Visibility::Public);
$galleries->add($album->id(), 'photo-team', $mediaId, 'The lake at dawn');
```

```twig
<twig:Gallery id="album" label="{{ page.album.title }}" :lightbox="true" :images="gallery_images(page)" />
```

## Requirements

PHP 8.5 or later with `ext-mbstring` and `ext-sodium`, Symfony 8.2 or later, Doctrine ORM 3.8 and phil/media-bundle.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
