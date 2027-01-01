# Answers, reports and claims

What the people around a listing say to one another: an administrator about a draft, its author about time, a reader about
what is out of date, and the person it lists about who should write it.

## Refusing a draft

Next to the button that publishes, the history of a listing has a form that refuses the draft with a reason, of 1 to 2000
characters. Its author and its editors read the reason on the form and on the history of the listing, with the date and
without the name of the administrator, until the draft changes or is published. What is online stays online.

```php
$directory->refuse($reference, 'fr', 'The summary names another shop.', new Actor('admin', admin: true));
$directory->refusal($reference, 'fr')?->reason;
```

The reason is kept on the draft it answers, and nowhere else: changing the draft deletes it.

## Saying that a listing is up to date

The form of a listing that is online has a button, "Everything is up to date", for its author, its editors and the
administrators. The page then says since when: "Confirmed on 2026-12-31." It is the only thing the public reads about
how current a listing is.

## Reports

With `reports: true`, the page of a listing offers the report form of `phil/moderation-bundle` to whoever is signed in.
The report waits in the queue of that bundle, and the public is told nothing of it: a report alone never harms a
listing.

```yaml
# config/packages/phil_moderation.yaml
phil_moderation:
    reasons: [outdated, spam, illegal, other]
```

A reason of the application's own takes its label from the key `reason.outdated` of the domain `phil_moderation`. The
routes of the report form are those of that bundle, which also says who the member is: a user that implements its
`ModerationMember`, whose identifier there is the one the directory knows them by, `getUserIdentifier()`.

In the queue, a listing has the type `directory.listing`. Hiding one takes it off its page, the list of its genre, the
related listings, the sitemap and the search; its author, its editors and the administrators still open its form, which
says that it is hidden. Who finds it, as its author chose, is left alone, for when it is restored. The directory deletes
no listing: removing one hides it. An author whose identifier is an e-mail address is not named in the queue, which
refuses them.

## Claims

With `claims: true`, the page of a listing has a link, "This listing is mine", for whoever is signed in and does not write
it yet. They say what shows that the listing is theirs; an administrator answers on the page of the claims of the genre,
`podcasts/claims`, which shows the 50 oldest that wait:

- **accepted, as an editor**: the person changes the listing from then on;
- **accepted, as the owner**: the person becomes its author, and the author before them stays an editor;
- **refused**, with a reason the person reads on the page of their claim. They may ask again.

Nothing is decided without an administrator. A person has one claim on a listing at most, which they may withdraw while
it waits, and `waiting_claims` claims waiting at once. A listing that is not online, or that the moderation hid, is not
found.

The bundle sends no message. Three events say what happened once it is written, with identifiers only:

| Event | When |
|---|---|
| `Application\Event\DraftRefused` | An administrator refused a draft |
| `Application\Event\ListingClaimed` | A person claimed a listing |
| `Application\Event\ClaimDecided` | An administrator accepted or refused a claim |

### What a claim keeps

The table `phil_directory_claim` keeps who asked, for which listing, the proof, the dates and the answer. The proof is
deleted as soon as the claim is answered, and the whole claim when it is withdrawn. A claim that was answered stays until
the account is erased. The export and the erasure of `phil/privacy-bundle`, and `Directory::eraseUser()`, cover them.
