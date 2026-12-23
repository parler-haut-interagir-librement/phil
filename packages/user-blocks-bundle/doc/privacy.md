# Privacy

With phil/privacy-bundle installed and the `doctrine` store, `Infrastructure\Privacy\UserBlocksPrivacy` answers its
access and erasure requests as the module `user_blocks`, the data subject being the member's identifier. Set
`privacy.enabled: false` to answer them yourself.

## Export

The export gives what the member chose:

```json
{
    "restrictions": [
        {"kind": "member", "target": "member-2", "level": "block", "since": "2026-06-01T10:00:00+00:00", "until": null},
        {"kind": "domain", "target": "example.com", "level": "mute", "since": "2026-06-01T10:00:00+00:00", "until": "2026-07-01T00:00:00+00:00"}
    ],
    "keyword_filters": [
        {"id": "01JD5Z…", "since": "2026-06-01T10:00:00+00:00", "until": null, "title": "Spoilers", "keywords": [{"keyword": "finale", "whole_word": true}], "contexts": ["feed"], "action": "hide", "expires_in": null}
    ]
}
```

It never gives the measures other members hold on them: a measure is private to whoever holds it, and the library
never tells its target. A member who holds nothing gets an empty export, and so does an identifier no member can have,
such as an email address. A measure or a filter that ended but was not purged yet is still listed: its row still holds
the data.

## Erasure

The erasure deletes the measures the member holds, those other members hold on them as a member, and their keyword
filters, in one transaction. The measures held on a group or a domain stay: they name no member. Running it again
finds nothing more and reports the same effects:

| Store | Effect |
|---|---|
| `<prefix>restriction` | `deleted` |
| `<prefix>filter` | `deleted` |

Without phil/privacy-bundle, call `UserBlocks::forgetMember()` when an account is erased.

## Measures of the instance

The export gives too, under `instance_lifts`, the kind and the
target of each one the member lifted for themselves, and the erasure deletes those lifts from
`<prefix>instance_lift`, even once the [measures of the instance](instance.md) are turned off. The measures of the instance belong to no member and are never exported.
