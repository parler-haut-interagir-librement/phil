# Usage

The bundle's public services are `Galleries`, what the editors do; `Contributions`, what the members add;
`GalleryPages`, what a viewer reads; and `GalleryMaintenance`, the erasure of an account. A member is named by the
stable identifier the application gives them; `null` is an anonymous visitor.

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

A new album is `private` unless told otherwise. An album the member does not see is not found (`AlbumNotFound`), so
that its existence is told to no one; one they see but do not edit is refused (`AccessDenied`). Without an event, an
album no longer takes the photos of its participants.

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

A photo is an image of the media library, at the end of its album; `move()` places it among every photo of the album,
counted from 0. A photo is shown only with an alternative text, its own or its medium's, and keeps one while it is
shown or hidden: `InvalidGallery` says so. The cover is one of the shown photos; hiding or removing it leaves the album
without one. Removing a photo or an album leaves its media in the library.

### The instant a photo was taken

phil/media-bundle serves images stripped of their EXIF: read the instant from the original before it is published.

```php
use Phil\GalleryBundle\Application\CaptureDate;

$takenAt = CaptureDate::of($uploadedFile->getPathname(), new DateTimeZone('America/Toronto'));
```

`DateTimeOriginal` is read in the offset of `OffsetTimeOriginal` when the camera wrote one, else in the time zone
given; a date left blank or zeroed is none, as is any date without `ext-exif`. Without an offset, a time the clock shows
twice, when it goes back, is the first of the two.

## Smart albums

```php
use Phil\GalleryBundle\Domain\ValueObject\SmartRule;

$galleries->gather($album->id(), $editor, SmartRule::of(tags: [$sunset], takenFrom: new DateTimeImmutable('2026-06-01')));
```

A smart album gathers the shown photos of the plain albums its viewer would see listed, never a private one: those
given every tag, in one of the categories or below one, and taken within the period, both ends included; the oldest
first, those without a date last. Only an empty album becomes smart, and it takes no contributions; `gather(…, null)`
makes it plain again. Tags and categories need phil/taxonomy-bundle: photos are tagged as resources of the kind
`gallery.photo`. The first 10,000 photos the terms name are gathered.

## Contributions

```php
$photo = $contributions->submit($album->id(), $member, $mediaId, 'Our tent', 'A green tent under pines');
```

An album takes the photos of any member who sees it (`ContributionPolicy::Members`), or of the participants of its
event (`Participants`), never of anyone when it is `Closed`. Each waits for an editor's `approve()`; a member has at
most `max_pending` waiting in one album, and refusals raise `ContributionRefused`. A contribution may lack an
alternative text: an editor gives it one before showing it.

With phil/moderation-bundle, each contribution is a new content of the type `gallery.photo`: the watched words read its
caption, the sandbox of the first post holds it in the queue, and a blocked one is removed and refused. A moderator's
decision then applies: `approve` and `restore` show the photo — one without an alternative text keeps waiting —,
`hide` hides it, `remove` removes it.

## Share links

```php
$secret = $galleries->share($album->id(), $editor);
$page = $pages->album($album->id(), null, $secret);
$galleries->unshare($album->id(), $editor);
```

The secret, returned only once by `share()`, carries 256 random bits; only its SHA-256 is kept, and a new secret
revokes the old link. A shared smart album shows what it would show an anonymous visitor.

## Pages

```php
$albums = $pages->albums($viewer, 50, 0);
$ofEvent = $pages->ofEvent($eventId, $viewer);
$page = $pages->album($albumId, $viewer, $secret, 50, 0);
$waiting = $pages->pending($albumId, $editor);
```

An `AlbumPage` holds the album, its `PhotoView`s — each photo with its medium and the text read in its place —, the
total and the bounds of the page; a photo whose medium is gone is left out. A listing returns 1 to 200 rows.

```twig
<div data-controller="phil--gallery-bundle--gallery-viewer"
     data-phil--gallery-bundle--gallery-viewer-position-text-value="{{ 'gallery.position'|trans }}">
    <twig:Gallery id="album" label="{{ page.album.title }}" :lightbox="true" :images="gallery_images(page, 'thumbnail', 640)" />
    <p data-phil--gallery-bundle--gallery-viewer-target="announcer" class="visually-hidden" aria-live="polite"></p>
</div>
```

`gallery_images(page, format, width)` gives each photo as the `Gallery` recipe of phil/ux-kit-bundle takes it: the
signed URL of its thumbnail in a format of phil/media-bundle, its alternative text, size, caption, credit and license,
and the original as its enlarged image. While a photo is enlarged, the viewer turns to the next one by the arrow keys —
reversed in a right-to-left page —, Home and End, or a swipe across it, stops at either end, and the announcer says
`Photo {position} of {total}`. Escape and the close button still close the dialog, and the focus goes back to the
thumbnail of the photo last shown.

## Export and erasure

```php
$maintenance->export($member);
$maintenance->forgetMember($member);
```

The export holds the member's albums and the photos they contributed. The alternative text of a photo is the one its
page shows.

The erasure removes their contributions still waiting; those shown or hidden forget who added them, and their albums go
to the `stand_in`. The share links of those albums are revoked; an editor may share them again.

With phil/privacy-bundle installed, `GalleryPrivacy` does both in a person's access and erasure requests, as the module
`gallery`, with nothing to configure. The image itself belongs to phil/media-bundle: the export names it by its
identifier, and removing a photo leaves its file in the library.
