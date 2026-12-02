# Pseudonyms

A member whose level opens the privilege `pseudonym` may contribute under a pseudonym — to ask a question in a course
without being recognized, to speak in a support group —, and the moderation still knows who.

```php
$pseudonym = $pseudonyms->mask('member-7', 'course:intro-php');
$pseudonym->handle; // "p-3f9a…", shown instead of the member's name
```

## The handle

The handle is `p-` and 20 hexadecimal digits of the HMAC-SHA-256 of the context and the member, under the key:

- the same in a context at every call, so that a conversation stays readable;
- unrelated from one context to another, so that two courses cannot link their pseudonyms;
- impossible to trace back to the member without the key.

A context is 1 to 100 letters, digits, `.`, `_`, `:`, `/` or `-` — `course:intro-php`, `forum/42`. The key is at least
32 bytes and read from the secrets vault; changing it changes every handle.

`mask()` throws `PrivilegeMissing` when the member's level does not open the privilege; a member who loses the level
keeps the pseudonyms already recorded, and wears no new one. Another privilege name is given as the last argument of
`Pseudonyms`.

## The moderation kept informed

The first time a member wears a handle in a context, the store records who, and the dispatcher receives a
`PseudonymAssumed` for the moderation's journal. A moderator unmasks a handle with a reason:

```php
$member = $pseudonyms->unmask($handle, 'course:intro-php', 'moderator-2', 'Threats in a reply');
```

Each call dispatches a `PseudonymUnmasked` with the moderator and the reason, for the audit journal, and returns the
member. A handle unknown in that context throws `UnknownPseudonym`; a string that is not a handle is never looked up.

The records are kept by an implementation of `Contract\PseudonymStoreInterface`, which never replaces the first record
of a handle; `InMemoryPseudonymStore` serves tests and scripts.
