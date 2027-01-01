# Listings

A listing is a content root of `phil/content-bundle` with one row per version, stage and locale. Its fields are the
capabilities of content-bundle — title and description of the excerpt, slug, Markdown body, workflow, SEO — and six
of the directory:

| Capability | Key of the data | Column |
|---|---|---|
| Contact | `contact`: the array of `ContactCardArray` | `contact` (`phil_contact`) |
| Address | `address`: the array of `AddressArray` | `address` (`phil_address`) |
| Location | `location`: `"45.5,-73.6"` | `location_latitude`, `location_longitude` |
| Related | `related`: listing identifiers by relation, `{"played_at": ["0190…"]}` | `related` (JSON) |
| What its genre adds | `fields`: values by field; `categories`: a list of keys or identifiers; `openingHours`: the array of `OpeningHoursArray` | `fields`, `categories`, `opening_hours` (JSON) |
| Edited by | `editedBy`: the user identifier | `edited_by` |

## Who may do what

| Action | Who | Voter attribute |
|---|---|---|
| Write a listing | anyone signed in, who becomes its author | — |
| Change it | its author, its editors, the administrators | `phil_directory.edit` |
| Name or remove editors | its author, the administrators | `phil_directory.editors` |
| Decide who finds it | its author, the administrators | `phil_directory.editors` |
| Say it is closed | its author, the administrators | `phil_directory.editors` |
| Publish it, or refuse it with a reason | the administrators | `phil_directory.publish` |
| Say it is still up to date | its author, its editors, the administrators | `phil_directory.edit` |
| Read it | everyone, once published | — |

A refusal of the voter carries its reason, which names no one.

An editor is a user identifier of 1 to 255 bytes; a listing has up to 50. Naming the author or an editor twice changes
nothing.

```php
use Phil\DirectoryBundle\Application\Actor;
use Phil\DirectoryBundle\Application\Directory;

$reference = $directory->create('podcast', 'fr', ['excerptTitle' => 'Le Gnome', 'slug' => 'le-gnome'], new Actor('ada'));
$directory->addEditor($reference, 'grace', new Actor('ada'));
$directory->edit($reference, 'fr', ['excerptDescription' => 'Un balado.'], new Actor('grace'));
$directory->publish($reference, 'fr', new Actor('admin', admin: true));
```

A refused action throws `ListingRefused`, a `DomainError`; content-bundle's own refusals throw `InvalidContent`, and an
address another listing already has throws `SlugTaken`. The controller shows them as form errors: an address taken is
said on the field of the address, in the reader's language.

## Related listings

`related` holds the listings a listing names, by the relations of its genre ([configuration](configuration.md)). It
replaces the whole set when given, `null` clears it, and its absence keeps it. `Directory` checks it before writing:

- each relation is written on the listing's genre — another is a `ListingRefused`;
- each listing exists and is of the relation's `to` genre, and is not the listing itself;
- one listing at most for a relation that is not `multiple`;
- a relation the configuration no longer declares is dropped.

```php
$directory->create('larp', 'fr', ['excerptTitle' => 'La Saga', 'related' => ['played_at' => [$site->resourceId]]], $admin);

foreach ($directory->related($site, 'fr') as $group) {
    $group->title();     // "Larps played here": the inverse title, on the larp site
    $group->listings;    // the published larps that name the site, by slug
}
```

`related()` gives the published listings a listing names, then those that name it, a `RelatedListings` per relation
and way, those with none left out. The listing's own relations are read as its page is served, along the locale's
fallback chain; the listings shown are those published in the locale with a slug, as in the list of a genre, read by
their identifiers in one query. Those that name it are looked up first (`RelatedLookup`, whose Doctrine adapter is
`DoctrineRelatedLookup`): the identifier and the `related` column of the live rows of the other genre that have some,
read as arrays without hydrating an entity, their JSON searched in PHP — no portable query searches a JSON column.
Only those listings are then read as published listings, by their identifiers, and kept when their published row names
the listing: the listings hydrated follow the listings related, not the size of the genre.
`relationsFrom($genre)` gives the relations a genre's form offers.

## The list of a genre

`Directory::published($genre, $locale, $offset = 0, $limit = null, $reader = Reader::SiteListings)` gives the
listings of a genre published in a locale, by slug, in one read of content-bundle's published rows
(`PublishedRowQuery`, filtered on the genre column and on who finds the listing for the `Reader` given), maybe a page
of them. A listing published without a slug has no page to link to, and is left out of the list, of the
related listings and of the sitemap.

`published()` also takes `category`, the key of a category of the genre, to keep the listings in it or under it, and
`withClosed: false` to leave out those that are closed.

## What its genre adds

`fields`, `categories`, `openingHours`, `contacts` and `prices` are taken when the genre has the option
([configuration](configuration.md#what-a-genre-adds)), and refused with a `ListingRefused` otherwise. Each replaces what
was there; `null` clears it, and its absence keeps it. The required fields of the schema are checked when a listing is
created, given or not.

```php
$directory->create('museum', 'en', [
    'excerptTitle' => 'Museum of clocks',
    'slug' => 'clocks',
    'fields' => ['founded' => 1902, 'themes' => ['History', 'Science']],
    'categories' => ['science'],
    'openingHours' => ['timezone' => 'America/Toronto', 'week' => [1 => '09:00-17:00'], 'specials' => []],
], $admin);
```

A category merged into another stays right: a version that names one that is gone shows the listing's current ones.

## Address and contact card

The page of a listing shows its postal address, its email addresses, phone numbers, web addresses and messaging handles
when its genre has `contact_details: true`. Neither the name nor the title of the contact card is shown. The form says
whether these details will be public.

It is `false` by default: listings already published may hold details no page showed. Turn it on for businesses and
places; warn the authors first.

## Contact cards of people and roles

With `contacts: true`, a listing has up to 50 contact cards, in the order its author chooses: the person who answers the
press, the one who takes the bookings. Each has a name, a title, email addresses, phone numbers, web addresses and
messaging handles, and is **reserved unless its box is ticked**: a reserved card is read in the form and in the draft
only, by those who write the listing and the administrators. `contact_details` changes nothing for them.

```php
use Phil\Contact\ContactCard;
use Phil\Contact\Email;
use Phil\DirectoryBundle\Domain\ValueObject\ListingContact;

$directory->edit($reference, 'en', ['contacts' => [
    ListingContact::of(ContactCard::of('Ada', title: 'Press', emails: [Email::of('press@example.org')]), public: true)->toArray(),
    ListingContact::of(ContactCard::of('Grace', title: 'Bookings'), account: 'grace')->toArray(),
]], $actor);
```

`account` is the identifier of the person on the site, when they have one: it is what gives them their card in an
export, and deletes it in an [erasure](#user-identifiers-and-their-erasure). It is never public.

`Directory::find()` and `served()` give the public cards only, without the accounts. The rows `published()` and `nearby()`
return, and the live version read through `ContentManager` of `phil/content-bundle`, **hold every card**: pass
`getContacts()` through `ListingContact::shown()` before showing them or putting them in an API.

## Prices

With `prices: true`, a listing has up to 50 prices, in the order its author chooses. Each has a label, an exact amount
with its currency or "free", and a short note. The page shows them as a list of terms, which a screen reader reads price
by price and a narrow screen shows without scrolling sideways.

```php
$directory->edit($reference, 'en', ['prices' => [
    ['label' => 'Adult', 'amount' => '25.50', 'currency' => 'CAD', 'note' => 'Taxes included'],
    ['label' => 'Under 12', 'free' => true],
]], $actor);
```

An amount is a string, never a float. Zero is refused: what costs nothing says `free`, and a price nobody knows is left
out.

## Closed listings

What a listing lists may close for good. Its author or an administrator says so on the page of its editors, with the day
when it is known. It takes effect at once, as who finds it does:

```php
$directory->close($reference, new DateTimeImmutable('2026-11-02'), new Actor('ada'));
$directory->close($reference, null, new Actor('ada'));   // closed, nobody knows since when
$directory->reopen($reference, new Actor('ada'));
```

Its page stays at its address and in the sitemap, and says that it is closed; so do the lists and the listings related
to it. `list_closed: false` on its genre leaves it out of the genre's list. A day to come is refused, by the time zone
where the day comes first.

## Who finds a listing

The author of a listing decides who finds it, with the `Indexing` of phil/indexing-consent: `Listing` implements
`HasIndexingConsent`. The choice is on the page of its editors, and takes effect at once, without waiting for a
publication: it is the listing's, not a version's.

| Choice | The list of its genre, the related listings | The search of the site | The sitemap | Its page |
|---|---|---|---|---|
| `Listed` | shown | found | listed | indexed |
| `NotIndexed` | shown | found | left out | `noindex, noarchive` |
| `Unlisted` | left out | left out | left out | `noindex, noarchive` |

**A new listing is `Unlisted`**, whether a person or `Directory::create()` writes it: publishing it gives its page an
address, and its author decides when others find it. The form says so, and where to change it. A genre with
[`listed: true`](configuration.md#what-a-genre-adds) starts its listings as `Listed`.

The search of the site is `phil/search-bundle`, which `phil/content-bundle` feeds. `VisibleListings` leaves the unlisted
listings out of its results at each search, so that the choice needs no new index. An application that reads the index
without `Search` filters them itself.

The page of a listing that is not listed tells robots `noindex, noarchive`, in its `X-Robots-Tag` header and its
`<meta name="robots">`; it stays reachable at its address, so that robots read the directive. The page carries the
choice on its request under `IndexingPolicy::REQUEST_ATTRIBUTE`, and phil/structured-data-bundle then prints no
JSON-LD for it.

```php
use Phil\IndexingConsent\Indexing;

$directory->changeIndexing($reference, Indexing::NotIndexed, new Actor('ada'));
$directory->listing($reference)->indexing();       // Indexing::NotIndexed
$directory->listing($reference)->isSiteListed();   // true
```

Only the author and the administrators change it; anyone else is refused with a `ListingRefused`. The choice is kept
in two columns of the listing, its value and whether the site lists it, which the queries of published rows filter
on: the list of a genre and the related listings keep what `Reader::SiteListings` allows, the sitemap what
`Reader::Sitemap` allows, in the same single query.

## Publishing and history

Every change is a version, exactly as for any content: changing a published version starts a new draft, and the
published one stays online until an administrator publishes the next. Each version records who changed it, in
`editedBy`.

By default the change of an author or an editor stays a draft; an administrator's change is published at once. With
`publish_every_change`, every change is published at once.

`Directory::history()` lists the versions of a listing in a locale, the latest first, each with its number, its title,
who changed it and when it was published, read in one query. `Directory::find()` reads the published listing of a
slug; an old slug gives the page with `movedTo`, which the controller answers with a 301. A listing taken offline has no
page, and keeps its address for when it goes online again.

## Publishing and withdrawing at a set moment

With `phil/scheduled-transitions-bundle`, a listing goes online, then offline, at the moment set for it. Before its
moment, it is not in the list of its genre, the related listings, the sitemap or the search of the site, and its page
is not found. The schedule is the one of `phil/content-bundle`, for a listing as for any content:

```sh
composer require phil/scheduled-transitions-bundle
```

```yaml
# config/packages/framework.yaml
framework:
    workflows: true
```

The bundle is registered in `config/bundles.php`, and `doctrine:migrations:diff` writes the migration of its table. The
workflow registry, `framework.workflows`, is how a due transition finds the workflow of the contents: without it, the
transition fails.

```php
use Phil\ContentBundle\Application\Contract\PublicationSchedule;
use Phil\ContentBundle\Application\Publication\Publication;

$reference = $directory->create('museum', 'en', ['excerptTitle' => 'Museum of clocks', 'slug' => 'clocks'], new Actor('ada'));

$listing = Publication::of($reference, 'en');
$zone = new DateTimeZone('America/Toronto');
$schedule->schedule($listing, 'publish', new DateTimeImmutable('2027-01-04 09:00', $zone));   // PublicationSchedule $schedule
$schedule->schedule($listing, 'unpublish', new DateTimeImmutable('2027-02-01 17:30', $zone));
$schedule->cancel($listing, 'unpublish');
```

**A background task applies what is due**: without one of these two, nothing goes online.

- A worker, with `symfony/scheduler` and `symfony/messenger`: `bin/console messenger:consume scheduler_phil_transitions`,
  kept running by systemd or Supervisor.
- Or a line of cron, every minute:

```bash
* * * * * bin/console phil:scheduled-transitions:run --limit=100
```

- **Who may schedule is for the application to check**: `PublicationSchedule` asks no one. Ask the voter for
  `phil_directory.publish` on the listing first.
- **What goes online is the draft approved by scheduling it.** When its author or an editor changes it before the moment,
  it stays offline, and the run says so and fails; schedule it again once read.
- What an administrator writes is published at once, and so is every change with `publish_every_change`. A listing written
  for later is written as `new Actor($user)`, without `admin: true`.
- Who finds a listing and whether it is closed do not wait for the moment: they are the listing's, not a version's.

## User identifiers and their erasure

A listing keeps the identifier of its author and of its editors, and each version the identifier of who wrote it
(`editedBy`): the string the actor carries, which `Actors` takes from the security token's `getUserIdentifier()`. The
editors page shows the author to those who manage the editors, and the history shows who wrote each version to the
listing's author, editors and administrators. When that identifier is an e-mail address, those people see each
other's addresses: an application that does not want that gives its users an opaque identifier, or overrides the
templates `editors` and `history` to show a display name instead.

The identifiers are kept as long as the listing and its versions are, which is for life: the history is the listing's.

With `phil/privacy-bundle` installed, its access and erasure requests cover the directory, as Law 25 and the GDPR
require: `Infrastructure\Privacy\DirectoryPrivacy`, the module `directory`, exports the listings the person wrote or
edits, with their role, every version they signed with what it says and why it was refused, their
[claims](claims-and-reports.md#claims) and their contact cards, without naming the others; its erasure takes their
identifier off the listings and the versions, with the reasons of their refusals, and deletes their claims and their
contact cards, in every version. A card is theirs when its account is their identifier, or one of its email addresses
is. The data subject is the identifier the actor carries, `getUserIdentifier()`: an application whose requests name the
person otherwise, and one without that bundle, erases the identifier itself:

```php
$directory->eraseUser('ada@example.com');   // how many listings and versions changed, and claims went
```

`eraseUser()` takes the identifier off the listings it wrote — they keep no author, and the administrators name their
editors — and off those it edits, and empties the `editedBy` of every version it wrote, draft and published, and deletes
its claims, in one transaction (`UserErasure`, whose Doctrine adapter is `DoctrineUserErasure`). The listings and their
versions stay, with what they say.

`DoctrineUserErasure` flushes every 500 listings and versions it walks (`DoctrineUserErasure::BATCH`) and detaches
those it loaded, so that its unit of work stays within one batch however large the directory is. A listing or a version
the caller loaded before `eraseUser()` stays managed and reads the erasure; so does every entity of another class, and a
change the caller made to them is flushed with the erasure.
