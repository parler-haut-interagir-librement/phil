# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/activitypub-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.1-alpha.

### Security

- With `delivery: messenger`, a text deleted or corrected while its delivery waited is no longer sent as it was: the
  delivery takes the text as it is now, and is dropped when the text was deleted or its readers changed. Before it, a
  server that did not answer could receive the former text up to four days later, after its deletion.
- `GroupRelay` marks the texts of other servers it relays as corrected or deleted, so that an earlier `Announce` of one
  no longer brings the former text back. The mark keeps the address and a digest in `phil_activitypub_objects`, never the
  text. The tables do not change.
- As soon as `Departure::announce()` tells that a member leaves, none of their texts still waiting is sent any more, nor
  relayed by a group: they left for up to four days, until `Departure::erase()`. The announcement itself leaves. A group
  no longer relays either a text of an actor `LocalActors` does not return any more. A `Departure` you build yourself
  takes `CurrentTexts` as its last argument, and `CurrentTexts` takes `LocalActors`; without them, nothing changes.
- When an account of another server announces that it leaves, its texts still waiting in the relay of a group are held
  back: they left for up to four days. The announcement by address, which holds no text, still leaves. `GroupRelay` keeps
  the address of each author of another server it relays in `phil_activitypub_objects`; the tables do not change. An
  `Inbox` you build yourself takes `CurrentTexts` as its last argument; without it, nothing changes.

### Added

- `Application\Delivery\CurrentTexts`, which a `DeliveryQueue` of the application that delivers later asks before each
  try. A `GroupRelay` you build yourself takes it as its second argument; without it, nothing is marked.

## 0.1.0-alpha - 2026-12-29

### Added

- The common ActivityPub layer: the vocabulary read strictly (`Address`, `Handle`, `Actor`,
  `RemoteActor`, `Activity`, `PublicKey`), WebFinger, the documents of the actors, the inbox and the shared inbox
  (follows kept and accepted, their undoing, the other activities dispatched as `ActivityReceived`), the instance
  policy (`blocked_instances`, `allowed_instances`), the outbox and its signed deliveries, once per shared inbox.
- The actors of other servers believed only when their own origin serves them as ActivityStreams, with their inbox on
  their host; a blocked server receives nothing, wherever its inboxes are, and a policy value that is no domain is
  refused.
- The HTTP signatures by RFC 9421, checked and made: the method, the whole address and the `Content-Digest` (RFC 9530)
  must be signed, `created` stays within `signature_max_skew`. A `Signature-Input` header chooses it; without one, the
  draft-cavage signature is checked (RSA-SHA256, `Digest`, `Date`). A false RFC 9421 signature is never caught up by the
  older one.
- The double knock: a request leaves signed by RFC 9421, then by draft-cavage when the server refuses it, and what each
  server accepts is remembered.
- A signed request received twice is refused, in either version.
- `as:Public` and `Public` read as the public collection.
- `LocalActors`, written by the application, says which actors the site has; without it the bundle stays idle.
- The followers in memory or in the application's store, the deliveries immediate or kept in memory.
- The storage in Doctrine DBAL (`store: doctrine`): eight tables, added to the schema of the ORM, for the followers, the
  follows to approve, the follows of the site, the texts published, the keys, the silent servers, the signature each
  server accepts and the signatures seen.
- The Messenger delivery (`delivery: messenger`): ten tries over some four days, and dead servers left alone.
- `manuallyApprovesFollowers`, `Followers` and the event `FollowRequested`: followers approved by hand.
- `ActorFinder` and `Follows`: actors of other servers found by `@name@host` or `!group@host`, and followed.
- `Publisher` and `Note`: texts published, updated and deleted, served at their address and listed in the outbox; the
  followers collection, which gives a number and no name.
- The event `ReplyReceived`, for the replies to the pages of the site.
- The event `RemoteActorGone`: an actor of another server erased, by its `Delete` or by the `410` of its server.
- `GroupRelay`, for the groups that Lemmy and Mbin read; `Votes`, off by default.
- `KeyRing`, `KeyRotation` and the command `phil:activitypub:rotate-key`; the private keys sealed in the database.
- `Departure`: the end of an actor, announced, then erased.
- `fetch_actor`: the reading of other servers signed, for those that ask for it; keys published apart read too.
- The pages of `phil/publishing` announced.
- The share page and its button, drawn with the PHIL UX kit, in English and French; the stylesheet of the page,
  `public/share.css`, is published by `assets:install`.
- The Flex recipe: the bundle, its configuration and its routes.
- `http://localhost` federated with in debug only.
- Five fuzz targets: the signature headers, old and new, the activity posted to an inbox, its text, and the actor of
  another server.
- The [threat model](doc/threat-model.md).
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
- Expired and revoked keys (FEP-521a) refused.
