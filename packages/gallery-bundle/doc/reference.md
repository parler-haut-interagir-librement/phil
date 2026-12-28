# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\GalleryBundle\PhilGalleryBundle` | The bundle: its configuration `phil_gallery` and its services. |
| `Phil\GalleryBundle\Application\Galleries` | What the editors do: albums, photos, smart rules, covers and share links; a public service. |
| `Phil\GalleryBundle\Application\Contributions` | The photos members add to an album open to them, held for approval; a public service. |
| `Phil\GalleryBundle\Application\GalleryPages` | The albums listed, those of an event, one album's photos and what waits in it; a public service. |
| `Phil\GalleryBundle\Application\GalleryMaintenance` | The erasure of an account; a public service. |
| `Phil\GalleryBundle\Application\GalleryDesk` | What the services share: albums and photos found for whoever acts, media checked, the clock, the most photos of an album. |
| `Phil\GalleryBundle\Application\AlbumPage` | One page of an album's photos, with the total. |
| `Phil\GalleryBundle\Application\PhotoView` | A photo with its medium and the text read in its place. |
| `Phil\GalleryBundle\Application\CaptureDate` | The instant a photo was taken, from its EXIF. |
| `Phil\GalleryBundle\Application\Contract\GalleryPolicy` | Who creates albums, who sees and edits each one. |
| `Phil\GalleryBundle\Application\Contract\EventParticipants` | Who took part in an event. |
| `Phil\GalleryBundle\Application\Contract\PhotoTerms` | The photos a smart album's terms name. |
| `Phil\GalleryBundle\Application\Contract\ContributionScreen` | Reads a contribution before an editor sees it, and may refuse it. |
| `Phil\GalleryBundle\Application\Exception\AlbumNotFound` | No album with that id, or none the viewer sees. |
| `Phil\GalleryBundle\Application\Exception\PhotoNotFound` | No photo with that id, or none the member edits. |
| `Phil\GalleryBundle\Application\Exception\AccessDenied` | A member who sees an album but may not change it, or create one. |
| `Phil\GalleryBundle\Application\Exception\ContributionRefused` | A contribution the album does not take from this member, or that its screen refused. |
| `Phil\GalleryBundle\Domain\Model\Album` | An album, plain or smart, and who sees it and adds to it. |
| `Phil\GalleryBundle\Domain\Model\Photo` | A photo of an album, its place, caption, alternative text, capture instant and status. |
| `Phil\GalleryBundle\Domain\ValueObject\SmartRule` | What a smart album gathers: tags, categories, a period. |
| `Phil\GalleryBundle\Domain\Visibility` | Public, members or private. |
| `Phil\GalleryBundle\Domain\ContributionPolicy` | Closed, members or participants. |
| `Phil\GalleryBundle\Domain\PhotoStatus` | Pending, published or hidden. |
| `Phil\GalleryBundle\Domain\Values` | The rules of the values the gallery keeps. |
| `Phil\GalleryBundle\Domain\Repository\GalleryRepository` | Where albums and photos are kept. |
| `Phil\GalleryBundle\Domain\Exception\GalleryException` | Every exception of the bundle. |
| `Phil\GalleryBundle\Domain\Exception\InvalidGallery` | A value an album, a photo or a rule cannot take, or a change its state refuses. |
| `Phil\GalleryBundle\Infrastructure\Doctrine\BinaryKeysListener` | The identifiers in `utf8mb4_bin` on MySQL and MariaDB, at the ORM's `loadClassMetadata`. |
| `Phil\GalleryBundle\Infrastructure\Doctrine\DoctrineGalleryRepository` | Albums and photos in Doctrine. |
| `Phil\GalleryBundle\Infrastructure\Memory\InMemoryGalleryRepository` | Albums and photos kept by one process. |
| `Phil\GalleryBundle\Infrastructure\Policy\ConfiguredGalleryPolicy` | The policy of the configuration. |
| `Phil\GalleryBundle\Infrastructure\Calendar\CalendarEventParticipants` | The participants of an event from the attendances of phil/calendar-bundle. |
| `Phil\GalleryBundle\Infrastructure\Taxonomy\TaxonomyPhotoTerms` | The photos tagged and filed by phil/taxonomy-bundle. |
| `Phil\GalleryBundle\Infrastructure\Moderation\ModeratedContributions` | Contributions screened by phil/moderation-bundle. |
| `Phil\GalleryBundle\Infrastructure\Moderation\GalleryModerationTarget` | The photos in the moderation queue, as `gallery.photo`. |
| `Phil\GalleryBundle\Infrastructure\Privacy\GalleryPrivacy` | With `phil/privacy-bundle`: the export and the erasure of a member, module `gallery`. |
| `Phil\GalleryBundle\Infrastructure\Twig\GalleryExtension` | `gallery_images()`, the images of the `Gallery` recipe of phil/ux-kit-bundle. |
| `Phil\GalleryBundle\Infrastructure\DependencyInjection\OptionalIntegrationsPass` | Removes each integration whose bundle is not enabled. |

The Stimulus controller lives in `assets/src/gallery_viewer_controller.js`; `assets/src/viewer.js` exports `SWIPE`,
`stepFrom()`, `swipeStep()` and `positionText()`.
