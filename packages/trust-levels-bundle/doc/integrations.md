# Moderation and other packages

## Trusted hiders of phil/moderation-bundle

phil/moderation-bundle lets a trusted member hide a content at once; the content waits in the queue until a moderator
restores it or confirms it. Who is trusted is its port `TrustedHiders`, which trusts nobody by default.

With both bundles installed and `moderation.enabled`, the port points at `TrustLevelsTrustedHiders`: a member may hide
once their level opens `hide_content` — `regular` on the default ladder —, or the privilege set under
`moderation.privilege`. An identifier the trust levels refuse is trusted with nothing. An alias the application set to
its own service stays: the bundle replaces only the default `NoTrustedHiders`.

## Pseudonyms

With `pseudonyms.key` set, the `Pseudonyms` service of phil/trust-levels is registered on the configured store: a
member whose level opens `pseudonym` contributes in a context under a handle no one can link to them or to their other
contexts without the key. The moderation unmasks a handle with a reason; `PseudonymAssumed` and `PseudonymUnmasked`
are dispatched on the Symfony event dispatcher for the audit journal.

```php
$handle = $pseudonyms->mask($member, 'course:intro-php')->handle;
$member = $pseudonyms->unmask($handle, 'course:intro-php', $moderator, 'Harassment report 42');
```

Keep the key in the secrets vault and never change it: a new key gives every member new handles.

## Export and erasure

With phil/privacy-bundle installed and the `doctrine` store, `TrustLevelsPrivacy` answers both of its contracts for
the module `trust_levels`, the data subject being the member's identifier.

The export holds, for the member the request is about:

| Key | What |
|---|---|
| `level` | The level, since when, since when it is no longer met while its grace runs, and the pin set by hand — kind, level, reason, moment —, never who set it |
| `pins_set` | The pins the member set on others, oldest first: kind, level, reason, moment, never the member pinned |
| `pseudonyms` | The pseudonyms they wear: context, handle and since when, by context then handle |

A part the member has nothing in is left out; a member the tables do not know gives an empty export.

The erasure runs under the member's lock, so that no evaluation writes the row back:

| Store | Effect |
|---|---|
| `<prefix>member` | Deleted: the member's row, their level, grace and pin |
| `<prefix>member.pin_by` | Redacted: the pins the member set on others name `[erased]` |
| `<prefix>pseudonym` | Deleted: the records of the pseudonyms they wear |

**A pseudonym does not outlive the erasure.** The content posted under it stays with its own module, which answers
for it; no moderator can unmask the handle any more. An application that must keep the link for an open
investigation sets `privacy.enabled: false` and answers with its own eraser, reporting the pseudonyms as `Survives`.

An identifier no member can have — an e-mail address, more than 191 bytes — exports nothing and erases nothing. The
erasure may be replayed: it finds nothing more and reports the same. With the `memory` store, nothing is registered.

## Notices of a change

With phil/notifications-bundle registered and `notifications.enabled`, `TrustChangeNotifier` listens to
`TrustLevelChanged` and tells the member, on the site's centre and by e-mail:

| Type | When | Importance |
|---|---|---|
| `trust_levels.raised` | The level rose — "you can now post links" | `medium` |
| `trust_levels.lowered` | The level fell, by the activity or by hand | `high` |

The bundle declares both types to phil/notifications-bundle; the application may change their channels under
`phil_notifications.types`. The notification is about the level reached, the subject `trust_level:<level>`, whose
label and page the application's resolver gives. Its data holds identifiers only:

| Key | What |
|---|---|
| `from`, `to` | The former and the new level |
| `reason` | `promoted`, `demoted`, `granted`, `restricted` or `released` |
| `privileges` | The privileges opened by a rise, or closed by a fall, separated by `:`; absent when there are none |
| `more` | How many privileges did not fit in 190 characters, when some did not |

The reason a moderator wrote and who they are never travel. A member whose identifier a notification cannot carry —
more than 190 bytes, or other than ASCII letters, digits, `_`, `.`, `:` and `-` — is not told, and the change stands.

```yaml
# translations/phil_notifications+intl-icu.en.yaml
trust_levels.raised.title: 'You are now {to}'
trust_levels.raised.body: 'New rights: {privileges}'
trust_levels.lowered.title: 'You are now {to}'
trust_levels.lowered.body: 'Rights withdrawn: {privileges}'
```

## Packages that ask for a privilege

The bundle registers `Phil\TrustLevels\TrustLevels` and `Phil\TrustLevels\TrustLadder` as services. A package that
checks a privilege by asking `TrustLevels` — phil/groups-bundle for `create_group`, for instance — reads the levels
the bundle keeps, without further configuration.

## Announcing a change

`TrustLevelChanged` carries the `TrustChange`: the levels before and after, the privileges `unlocked` and `lost`, and
the reason given by hand. The bundle's notices listen to it when phil/notifications-bundle is there; listen to it
yourself to announce a change another way.

```php
#[AsEventListener]
public function onTrustLevelChanged(TrustLevelChanged $event): void
{
    foreach ($event->change->unlocked as $privilege) {
        // notify $event->change->member
    }
}
```
