# Federation

## Finding an actor

Another server turns `@alice@example.com` into an actor by asking
`GET /.well-known/webfinger?resource=acct:alice@example.com`. `WebFinger` answers when the host is among `hosts` and
`LocalActors::byUsername()` returns an actor, with a `self` link to its document; the answer allows every origin, as
RFC 7033 asks. A Lemmy group, `!jdr@example.com`, and a Mastodon handle, `@alice@example.com`, read the same.

`GET /actors/{username}` serves the document of the actor as `application/activity+json`: its type (`Person`,
`Group`, `Service`, `Application` or `Organization`), its inbox, outbox and followers, its shared inbox when it has
one, and its public key, whose id is the `keyId` of its signatures.

## Signatures

Every request to an inbox is signed, in one of the two generations of HTTP signatures the Fediverse speaks:

| | RFC 9421 | draft-cavage |
|---|---|---|
| Chosen by | A `Signature-Input` header | Its absence |
| What must be signed | `@method`; the whole address, by `@target-uri`, or by `@authority` with `@request-target` or `@path` and `@query`; `content-digest` with a body | `(request-target)`, `host`, `date`, and `digest` with a body |
| The date | `created`, and `expires` when it is there | `Date` |
| The digest of the body | `Content-Digest` (RFC 9530), SHA-256 or SHA-512 | `Digest`, SHA-256 |
| The algorithm | `rsa-v1_5-sha256`, or none named | `rsa-sha256` or `hs2019` |

A request with a `Signature-Input` is checked by RFC 9421 alone: when that signature is false, the older one is not
tried, even when the request holds both. The community group that writes the profile suggests to try it; the bundle
does not, so that a refused signature stays refused. `HttpSignatureVerifier` refuses, with `401`:

- a request without a signature, with several, or whose signature names no key or is not base64;
- another algorithm, or a key that is not an RSA key;
- a signature that covers less than the table asks;
- a date further from the clock than `signature_max_skew`, or past `expires`;
- a digest that does not match the body;
- a signature received already;
- a key that cannot be read, that its actor does not hold, or that does not verify the signature; the key of another
  server than the actor's is refused before it is read;
- a key past its `expires` or `revoked` date, written on the key or on its twin under `assertionMethod` (FEP-521a).

The key is read from the document of the actor, without the fragment of the `keyId`, through `phil/safe-http`: only
public addresses, time and bytes bounded. The document must name the address it was read at, so that a server cannot
speak for an actor of another. A key published at an address of its own, as GoToSocial does, names its owner on the same
server, whose document is then read and is the one believed.

The site signs what it sends by RFC 9421: `@method`, `@target-uri` and `content-digest`, with `created`, `keyid` and
`alg`, which Mastodon 4.5 and later verify. When the server answers `400`, `401` or `403`, or `500` the first time it
is met, `DoubleKnock` sends the request again signed by draft-cavage. The generation a server accepted is remembered
and tried first from then on, and the other one when it is refused: a server that moves to RFC 9421 is followed.

Some servers answer only a signed reading: Mastodon in secure mode, and GoToSocial. Name in `fetch_actor` the actor that
signs the site's, best one of the type `Application` that is nobody, so that no member is seen reading.

## The version followed

The bundle follows the ActivityPub recommendation of 23 January 2018, the standard in force. ActivityPub 1.1 is a
working draft, and the bundle claims no conformance to it; what it does is compatible with both. In particular, a
delivery left out by the instance policy, which the draft allows in so many words, and the public collection read as
`as:Public` too.

## The inbox

`Inbox::receive()` reads the activity, checks the server of its actor against the instance policy — `403` before any
request to it —, checks the signature, then demands that the signer be the actor of the activity.

| Activity | What follows |
|---|---|
| `Follow` of an actor of the site | The follower is kept and an `Accept` is delivered to its inbox, or the request waits when the actor approves its followers by hand. |
| `Undo` of a `Follow` | The follower, or its request, is removed. |
| `Accept` or `Reject` of a `Follow` the site sent | The follow is recorded as accepted, or removed; `ActivityReceived` is dispatched too. |
| `Delete` of the sender itself | The bundle forgets it, as a follower and as followed, and dispatches `RemoteActorGone`; `ActivityReceived` is dispatched too when its signature could be checked. |
| Anything else | `ActivityReceived` is dispatched, with the activity, its sender and the actor of the inbox (none for the shared inbox). |

A server often erases an actor before its `Delete` leaves, and nobody can read its key any more. The bundle then asks
for the actor at its own address: a `410` from its server stands for the signature, any other answer refuses the
`Delete`.

The inbox answers `202` once the activity is handled, `400` for a body that is not an activity the bundle reads, and
`413` past `max_bytes`. The types read are `Create`, `Update`, `Delete`, `Follow`, `Accept`, `Reject`, `Undo`,
`Announce`, `Like`, `Dislike`, `Flag` and `Block`; another one is refused, so that a type nobody handles is not taken
for accepted.

## The outbox

`Outbox::publish()` delivers an activity of an actor of the site to each of its followers, once per server that has a
shared inbox; `Outbox::send()` delivers to one actor. Each delivery names the actor that signs rather than holding its
key, so that a queue that keeps it never keeps a private key. `Deliverer` signs it and posts it: a `2xx` delivers it, a
`5xx`, `408`, `429` or silence asks for a retry, any other answer, a redirect among them, abandons it, as does an actor
the site no longer has.

A server the policy refuses receives nothing, whether it is the server of the actor or that of its inbox, and the
messages already waiting when it is blocked are dropped. ActivityPub lets an inbox be anywhere; the bundle asks that it
be on the host of its actor, as Mastodon, Lemmy and the others have it, so that blocking a server blocks its actors. An
actor with its inbox elsewhere is refused. A shared inbox elsewhere is only a shortcut: the actor is reached at its own.

With `delivery: messenger`, a delivery that asks for a retry goes back to its transport after 1 minute, then 5 and 30
minutes, 2, 6 and 12 hours, and three times a day: ten tries over some four days, whatever the retry strategy of the
transport. A server silent for `dead_after_days` receives one try a day; the other deliveries to it are dropped, until
it answers one, were it by a refusal. With `delivery: immediate`, nothing is tried again.

Before each try, the text is read again: corrected since, it leaves as it is now; deleted since, or its readers changed,
the delivery is dropped, and the `Update` or the `Delete` follows in a delivery of its own.
A text whose author announced its departure is dropped too, an author of another server whose text a group relays
included. That holds for the texts of
the `Publisher` and for what a group relays through `GroupRelay`. The bundle cannot tell for a text the application sends
through `Outbox` without the `Publisher`: it leaves as it was.
