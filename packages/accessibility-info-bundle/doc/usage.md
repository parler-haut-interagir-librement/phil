# Usage

## Publishing the information

The application writes the information of each venue or event under a key — 1 to 64 lower-case letters, digits or
`-` — through `InfoStore`:

```php
use Phil\AccessibilityInfoBundle\Domain\Contract\InfoStore;
use Phil\AccessibilityInfoBundle\Domain\ValueObject\InfoKey;

$infos->save(InfoKey::of('salon-2026'), $info); // an AccessibilityInfo of phil/accessibility-info
```

The public page is then served at `/accessibility-info/salon-2026` in English and `/infos-accessibilite/salon-2026` in
French: the wheelchair summary, the disruptions under way or announced first, then each piece CAN-ASC-5.2.1 asks to
publish that the information holds. The texts of the organisation keep their line breaks; a map or a photo is linked
only when its reference is an `https://` address or a path of the site. The page carries the schema.org description of
the place — an `Event` at a `Place` for an event — with its `amenityFeature` values.

## The organiser page

`/accessibility-info/salon-2026/organizer` (`/infos-accessibilite/salon-2026/organisation`) lists what the standard
asks to publish that is still missing, each with its subclause, such as `13.2 a) i` for the map. Symfony Security
decides who opens it: the configured attribute, `ROLE_ADMIN` by default, is checked on the key before the information is
looked up, so a refusal does not tell whether the key exists. The page is never cached.

## The access needs of the participants

With `access_needs.enabled`, the application keeps what each participant declares needing — supports of the
information, a support person, a note in their own words — through `AccessNeedsVault`, from its own registration form:

```php
use Phil\AccessibilityInfo\Feature;
use Phil\AccessibilityInfoBundle\Application\AccessNeedsVault;
use Phil\AccessibilityInfoBundle\Domain\ValueObject\AccessNeeds;

$vault->declare($key, $user->getUserIdentifier(), AccessNeeds::of([Feature::QuebecSignLanguage], supportPerson: true, note: 'Front row'));
$vault->of($key, $user->getUserIdentifier());       // what they declared, to show them again
$vault->withdraw($key, $user->getUserIdentifier()); // declaring no need withdraws them as well
```

The needs are sealed before they reach the store, bound to the key and the participant: a sealed value copied to
another row does not open. The organiser page opens them all, counts each feature, and sets it against the
information: provided, on request and to arrange, or not offered at all. The vault does not check who calls it; the
application calls it for the participant themselves, and only the organiser page reads the needs of everyone.

The note may hold health details: the application keeps the needs only as long as the event requires and withdraws
them afterwards, as the privacy policy says.

With phil/privacy-bundle installed, `AccessNeedsPrivacy` joins a person's access and erasure requests, with nothing to
configure: it gives every need the participant declared, and deletes them all, as the module `accessibility_info`. The
person is the participant identifier the application declares with. Needs that no longer open are named by their key in
the export, and deleted like the others. Without that bundle, call `$vault->everythingOf()` and `$vault->forget()`.
