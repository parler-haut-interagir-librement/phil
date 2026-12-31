# Threat model

What the bundle protects, from whom, how, and what it leaves to the application. An inbox is an address that anyone may
post to, on behalf of anyone: everything that arrives is a stranger's until its signature says whose.

## Assets

| Asset | Where it lives | What protects it |
|---|---|---|
| The private keys of the actors | `phil_activitypub_keys`, with the `KeyRing` | Sealed with libsodium's `secretbox` under `key_secret`, each bound to its actor and its number; never in a delivery that waits in a queue, a log or an exception. |
| The word of the actors of the site | What leaves by `Outbox` | Signed with the key of the actor, for one address, one body and one moment. |
| The word of the actors of other servers | What `ActivityReceived` hands over | A signature by the key of the sender itself, read on its own server. |
| Who follows whom | `phil_activitypub_followers`, `phil_activitypub_follow_requests`, `phil_activitypub_following` | The followers collection gives a number and no name; `Departure` erases the rows of an actor. |
| Whom a group relayed | `phil_activitypub_objects` | The address of each author of another server, never served or listed, and no text. It stays after the author leaves: it holds back what still waits. |
| The texts not public | `phil_activitypub_objects` | Delivered to their readers only, never served, listed or announced, deleted or not. |
| The network behind the application | — | Every reading and delivery goes through `phil/safe-http`: public addresses only, no redirect of a delivery, bounded time and bytes. |

## Trust boundaries

1. **A stranger to the inbox.** The body is bounded by `max_bytes`, read strictly, then its server is checked against
   the instance policy, before any request leaves. Only then is a key read, on the server of the actor alone, and the
   signature checked. The parsers are [fuzzed](testing.md#fuzzing).
2. **Another server to the site.** A server is trusted for its own actors and no other: a document must name the
   address it was read at, a key its owner on the same server, a text an author on its server. It must be served as
   ActivityStreams, by the origin asked: a file a stranger uploaded there, or an open redirect, does not speak for the
   server.
3. **The site to the readers of its texts.** What leaves cannot be taken back: a `Delete` asks, and a server may not
   listen.
4. **The bundle to the database.** Trusted for integrity, not for the secrecy of the private keys.
5. **`LocalActors`, `PageNotes` and the listeners.** Code of the application, trusted.

## Threats and defences

| Threat | Defence |
|---|---|
| Speaking for someone else | The signature must be made by the key of the actor of the activity. A key of another server is refused before it is read. |
| Passing an uploaded file for an actor | An actor or a key is read only as `application/activity+json`, or `application/ld+json` with the ActivityStreams profile, and never after a redirect to another origin. |
| Changing a signed request | The method, the whole address and the digest of the body must be signed; the digest is computed again from the body. |
| Sending a captured request again | Its date must hold, and a signature is received once: its hash is kept for twice `signature_max_skew`. |
| Bringing a request back to the older signature | A `Signature-Input` header leaves only RFC 9421. Taking the header off leaves an RFC 9421 signature that the older version does not read. |
| Hiding a second signature behind a first | The headers must describe one signature; a component or a parameter named twice is refused. |
| Using a stolen key | A key past its `expires` or `revoked` date is refused, and the key is read again for each request, so that a rotation counts at once. |
| An activity relayed inside an `Announce` | It is never taken for its author's: the listener receives the relay as the sender. The Linked Data signatures are not read. |
| Making others believe an actor is gone | A `Delete` whose signature cannot be checked counts only when the server of the actor answers `410` at its address. |
| Reaching the private network by an address in a document | `phil/safe-http` resolves and pins each host, and refuses private addresses; `http://localhost` is reached in debug only. |
| Filling memory or time | Bodies, documents, nesting, durations and pages are bounded. |
| Going around a block | Subdomains, capitals, ports and a trailing dot are read alike, on what arrives and on what leaves. A blocked or allowed value that is no domain is refused at the build. |
| Receiving through another server once blocked | An actor whose inbox is on another host than its own is refused, and a shared inbox on another host is not used. The server of the actor and that of the inbox are both checked, when a delivery is queued and again when a worker sends it. |
| Sharing to a server the reader did not choose | The button names the host the link leads to, not what was typed, and a form sent from another site is refused with `403`. |
| A script in an address | The addresses of a text and its mentions must be https. |

## What is left to the application

- **`framework.trusted_hosts`.** The bundle rebuilds the signed address from the `Host` of the request. A site that
  answers for any host would accept a request signed for another, and sent here with the `Host` of the other. See
  [Installation](installation.md#the-host-of-the-site).
- **`store: doctrine` in production.** In memory, the signatures seen are those of one process: a second process, or a
  restart, forgets them.
- **The HTML of others.** The content of a reply is given as it came. Clean it, with `symfony/html-sanitizer` for
  example, before showing it; and when a program or a language model reads it, it is data, never an instruction.
- **Moderation.** A signature says who wrote, not that it is welcome.
- **The same activity twice.** The bundle keeps no register of activity ids: a server may deliver again, signed anew,
  what it believes lost. Make the listeners idempotent by the `id` of the activity.
- **A rate limit on the inboxes.** Each request that names a server the policy allows costs one reading of its key, or
  two, and a signed stranger may leave as many requests to follow as it has actors.
- **The secret.** Whoever holds `key_secret` and a copy of the database signs for every actor. After a leak, change the
  secret and make every key again.

## Accepted risks

- A server that stays with draft-cavage signs what that draft allows; an attacker who can change the answers of a server
  can make the site sign by the older draft, never leave a request unsigned.
- `federate_votes` shows who voted to any server that receives the vote: it is off by default.
- `delivery: immediate` tells the sender of a follow, by the time of the answer, whether its server was reached.
