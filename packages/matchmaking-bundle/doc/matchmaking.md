# Matchmaking

`Phil\MatchmakingBundle\Application\Matchmaking` is the main service; `ContactCards` exchanges contacts by QR code.
Which member may call which method — the author to edit, extend, close, accept, decline or note an attendance; the
respondent to withdraw — is the application's authorization.

## Participation

Every step but closing and declining first asks `Participation` whether the member may take part, and throws
`ParticipationRefused` otherwise.

- `guardian_consent`: a member `phil/guardian-consent` does not keep as a minor takes part. A minor below the age of
  consent takes part once a guardian granted the feature `guardian_feature`; past it, once they confirmed their own
  choices. The author and the partner are both asked again when the response is accepted: a guardian may have
  withdrawn their consent since.
- `adults_only`: only a member whose age is known and at least `adult_age` takes part.

A listing's minimum age, and the one of the configuration, still apply on top: an unknown age meets none.

## Posting

`draft()` keeps a new search seen by its author only; `submit()` publishes it, or sends it to the moderators when
`moderation` is `before_publication`. Both `draft()` and `edit()` take an optional `AcceptanceMode`; without one, a
search keeps the mode it had, or the site's `default_acceptance`. `edit()`, `extend()` and `close()` follow the rules
of `phil/listings`: under `before_publication`, a published or expired search goes back to the
moderators once edited. A listing of another kind, or none, is an `UnknownListing`. `draft()` never replaces a listing:
an identifier already taken, by the author's own listing too, is an `IdentifierTaken`.

## Searching

`search()` takes a `PartnerQuery`: the wanted criteria, a `PlacePreference` and how many partners to show, 20 by
default, 100 at most. It returns the visible searches, newest first, whose criteria meet every wanted one and whose
place the searcher admits, and never:

- the searcher's own;
- one whose author and the searcher blocked each other, either way;
- one whose minimum age the searcher does not meet; the searcher's age is asked once, and only when a listing has one.

Each result is a `PartnerMatch`: the listing's identifier, title, criteria, area without the exact place, minimum age
and expiry, never its author. One search reads at most 1 000 visible listings, so that its cost stays bounded however
many are posted.

`PlacePreference::online()` admits online listings, `near($area)` the listings of that area, `nearOrOnline($area)`
both. Areas are compared on their public label only, case-folded (`Montréal` meets `MONTRÉAL`, `Straße` meets
`STRASSE`).

## A search that widens

`searchWidening()` takes a `WideningSearch`: when the searcher started waiting, how many partners to show, and one to
five `WideningStep`s, each a `PartnerQuery` and the minutes to wait before it runs, never less than the step before.
The steps whose wait has passed run narrowest first, and each adds only the listings the narrower ones did not find,
as a `WidenedMatch` that names its step:

```php
$found = $matchmaking->searchWidening($member, new WideningSearch(
    $waitingSince,
    20,
    new WideningStep(new PartnerQuery($wanted, PlacePreference::near('Laval'))),
    new WideningStep(new PartnerQuery($wanted, PlacePreference::near('Montréal')), 60),
    new WideningStep(new PartnerQuery($wanted, PlacePreference::nearOrOnline('Montréal')), 24 * 60),
));
```

The application keeps `$waitingSince`; the bundle keeps no state between two calls.

## Responding and introductions

`respond()` sends a response: the member's consent to be put in touch. What follows depends on the search's
`AcceptanceMode`:

- `Instant`: the response introduces the two members at once and comes back accepted. The author is asked whether
  they may still take part before the response is sent, so that a refusal leaves no response behind.
- `Application`, the default: the response is an application, pending until the author decides or its deadline,
  `answer_days` after it was sent, passes.

An identifier another response has is a `ResponseRefused` with `identifier_taken`, and that response stays as it was.

`accept()` introduces the two members, returns an `Introduction` and dispatches `PartnersIntroduced`; from then on the
application may open a conversation between them and show the partner the exact place. `decline()` refuses an
application, with a `DeclineReason` from `DeclineReason::choosable()` — full, schedule, not a fit, other — or none, and
dispatches `ResponseDeclined`. `declineReason()` gives the reason to the candidate alone: the author and anyone else
read null. `withdraw()` takes a response back; withdrawing an accepted one dispatches `IntroductionEnded`.

Every response gets a `ResponseRecord`: its author, its deadline, its decision, its decline reason and its attendance.
A response sent before records were kept gets one, without deadline, at its next decision.

## Attendance

After the meeting, the author notes with `noteAttendance()` whether an introduced partner came, was excused or was
absent; a later note replaces it. `attendance()` gives it to the author alone. The bundle counts nothing and shows no
score: a missed meeting never follows a member to another search.

## Response time

With `response_time: true`, the application gives a `ResponseTimeOptIns` service that says which members chose to
show it; it is off until a member turns it on. `responseTimeOf()` then gives the search's author's `ResponseTime`: the
median of their latest 20 decisions on applications, once they decided 3, and `hours()` rounded up for "usually
answers within N hours". An application left to lapse counts with the time it waited until its deadline.

## Contacts exchanged by QR code

`ContactCards` swaps contacts the way badges are scanned at a meetup, with consent on both sides:

1. `offer($member)` returns a code to render as a QR image. Showing it is the member's consent to give their contact
   to whoever scans it while it works: 15 minutes by default, `contact_code_minutes`.
2. The scanner's application reads the code, asks them to confirm that they give their own contact in return, then
   calls `exchange($code, $id, $scanner)`. The code must carry the site's signature and not have expired; both members
   must still take part, and neither may have blocked the other — the same refusal either way.
3. `mayShowContact($viewer, $other)` says whether the viewer may see the other's contact: they exchanged, and neither
   blocked the other since. Which details it shows is the application's.

Scanning the same member again gives back the exchange they share; an identifier the exchange of other members has is an
`IdentifierTaken`. `annotate()` keeps a note of up to 500 characters
that only its author reads; `forget()` removes the exchange for both; `exchangesOf()` lists a member's, newest first.

A code is the address of the page `contact_url`, signed by Symfony's `UriSigner`:
`https://example.com/contact?_expiration=1797000000&_hash=…&member=ann`, the member's identifier and a Unix time. The
key is derived from `contact_secret` (the kernel's secret by default), so that the framework's `uri_signer`, which
signs whatever address the application asks under the kernel's secret, cannot make one. The page hands the whole
address to `exchange()`, which reads only the spelling its offer signs. A code carries no personal data beyond the
identifier.

## Expiry and lapsed applications

`sweep()` expires the published searches whose expiry has come and, for each one within `reminder_days` of its expiry
that may still be extended, dispatches `ListingExpiresSoon` once. It then declines the applications past their
deadline with `DeclineReason::NoAnswer` and dispatches `ResponseDeclined` for each. One run reads 100 listings and 100
applications by default, 1 000 of each at most. `phil:matchmaking:sweep --limit=…` runs it and writes counts only.
