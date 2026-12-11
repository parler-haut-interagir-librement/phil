# Configuration

The bundle's configuration lives under `phil_gallery`:

```yaml
# config/packages/phil_gallery.yaml
phil_gallery:
    store: doctrine
    entity_manager: default
    editors: [photo-team]
    members_create_albums: false
    max_photos: 2000
    max_pending: 20
    calendar_member_kind: member
    moderation: true
    stand_in: former-member
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `store` | `doctrine` | Where albums and photos are kept: `doctrine`, or `memory` for tests. |
| `entity_manager` | `default` | The Doctrine entity manager of the tables. |
| `policy` | `null` | The service, a `GalleryPolicy`, that decides who creates, sees and edits albums; `null` for the editors below. |
| `editors` | `[]` | The members who create and edit every album, when no policy is named. |
| `members_create_albums` | `false` | Lets every member create albums, which they then edit, when no policy is named. |
| `max_photos` | `2000` | The most photos an album holds, contributions waiting included; 10,000 at most. |
| `max_pending` | `20` | The most contributions of one member waiting in one album. |
| `participants` | `null` | The service, an `EventParticipants`, that says who took part in an event; `null` for the attendances of phil/calendar-bundle when it is enabled. |
| `calendar_member_kind` | `member` | The kind of the calendar members the gallery members are, for those attendances. |
| `moderation` | `true` | Hands each contribution to phil/moderation-bundle when it is enabled, and its photos to the moderation queue. |
| `stand_in` | `former-member` | The member the albums of an erased account are given to. |

## The policy of the configuration

Without a `policy`, `ConfiguredGalleryPolicy` decides: the `editors` create and edit every album; the owner of an
album edits it; with `members_create_albums`, every member creates albums. A `public` album is seen by anyone, a
`members` album by every signed-in member, a `private` album by its editors alone. The albums listed, and those a
smart album gathers from, are the `public` ones, and the `members` ones for a member.

A member is the stable identifier the application gives them — a UUID, an OIDC `sub` —, never an e-mail address.
