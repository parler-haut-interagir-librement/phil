# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

## Ports the application gives

| Port | Without it |
|---|---|
| `Phil\Listings\Contract\BlockList` | Required: who blocked whom |
| `Phil\Listings\Contract\MemberAges` | Required: the age of a member |
| `Application\Contract\SuspendedMembers` | No member is suspended |

## Ports with an adapter

Alias one to replace the bundle's.

| Port | Adapter |
|---|---|
| `Application\Contract\PhotoStore` | `MediaPhotoStore`: `phil/media-bundle` |
| `Application\Contract\HandoverEvents` | `CalendarHandoverEvents`, when `phil/calendar-bundle` is registered; without one, no ad names an event |
| `Domain\Contract\AdRepository`, `Domain\Contract\AdResponseRepository` | Doctrine ORM |

A `PhotoStore` of your own removes the metadata of the photos before anyone receives them: a photo taken at home carries
its position. One it does not take, too heavy for it for instance, throws `InvalidAd` with the problem `invalid_photo`.

## Events

Each carries identifiers, never a text a member wrote except the reason of a moderator, and is dispatched once the change
is written. The bundle sends no message: the application does, on these events.

| Event | When |
|---|---|
| `AdPublished` | The ad is shown to everyone: for the first time, approved, relaunched, or extended once expired |
| `AdAwaitsReview` | It waits for a moderator; `reported` says that reports hid it |
| `AdRejected` | A moderator turned it down, or removed it: `removed` |
| `AdExpiresSoon` | It expires soon, and may still be extended |
| `AdClosed` | Its author closed it, with the `outcome` |
| `ResponseReceived` | A member responded |
| `ResponseAccepted` | The author accepted: put both in touch |
| `ResponseDeclined` | The author declined, or the ad closed: `reason` |
| `ResponseWithdrawn` | The member took their response back |

`ResponseAccepted` says, for the author and for the member, whether it is the first contact they make through the ads: the
moment to show them `_fraud.html.twig`, or to send its text.

## Templates

Replace one under `templates/bundles/PhilClassifiedsBundle/`. The comment at the top of each says what it receives. Twig
escapes every text members type: a template that prints one with the filter `raw` lets them write in the page.

| Template | What it shows |
|---|---|
| `_ad.html.twig` | An ad, with its photos, fields, place, event and public places |
| `_card.html.twig` | An ad in a list |
| `_photo.html.twig` | A photo |
| `_handover.html.twig` | The event, and when the author is there |
| `_places.html.twig` | The public places of an ad, or all those of the site |
| `_notice.html.twig` | The warning of a category, with the official list of recalls |
| `_fraud.html.twig` | The common frauds |

They use these functions and filters: `classified_category(ad)`, `classified_fields(ad)`,
`classified_photos(ad, limit)`, `classified_covers(ads)`, `classified_places(ad)`, `classified_locale()`,
`price|classified_price` and `handover|classified_hours`.

## Privacy

With `phil/privacy-bundle`, an access request exports the ads of a member, the responses they sent and the titles of the
ads they reported. An erasure request deletes their ads, with the photos and the responses to them, and the responses
they sent; it also forgets which ads they reported.
Without it, `AdUpkeep::delete()` deletes the ads the application gives it.
