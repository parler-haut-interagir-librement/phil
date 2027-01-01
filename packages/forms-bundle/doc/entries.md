# Entries and retention

## What is kept

An `Entry` holds the values, one per field asked in the form's order, when it came, its language, and when it is
deleted, what names the person it is about ([below](#who-an-entry-is-about)), and `sent_key`, a keyed hash of the page
sent and its values, which recognizes the same page sent twice. **Nothing else** about the visitor is kept: no IP
address, no browser, no cookie. The spam protection reads the client to limit its rate, and
keeps nothing either.

```php
$repository->entries($form, limit: 50, offset: 0);   // newest first
$repository->entry($id);
```

## Who an entry is about

An access or erasure request names a person; their entries must be found without reading every one. An entry
keeps one of two things, or both:

- **The identifier of the person**, when they were known as they sent it: `CurrentSubject::current()` — by
  default the user signed in through Symfony Security, by `getUserIdentifier()` — is passed to
  `Submissions::submit()` and kept in `subject`, as `Entry::subjectKey()` makes it: as it is when it is 1 to 255
  bytes without whitespace or control characters, as `phil/privacy-bundle`'s `DataSubject` is; otherwise —
  `Jean Dupont`, a longer identifier — as `sha256:` and its SHA-256, so that such a person still sends the form. A
  request then names them by that key, `DataSubject::fromString(Entry::subjectKey('Jean Dupont'))`. An application
  whose requests name people otherwise aliases `CurrentSubject` to its own service.
- **The digest of an address**, for a visitor: a form designates one of its email fields
  (`Form::identifyBy('email')`), and the entry keeps `email_digest`, the HMAC-SHA256 of the address trimmed and
  lower-cased, under a key derived from `phil_forms.digest_key` by HKDF-SHA256 for that usage alone
  (`phil_forms.email_digest`), so that the digests never match the pseudonyms another bundle keeps for the address. The address is found however it was written, and cannot be
  tried against the digests without the key. [Changing the key](#changing-the-key-of-the-addresses)
  needs the old one kept. The digest reaches only the entries sent without an identifier: an entry a
  signed-in person sent is found by their identifier alone, whatever address they typed, since a request by address
  proves only its mailbox.

```php
$repository->about('member-7', $digester->digest('ada@example.com'));   // oldest first
```

With `phil/privacy-bundle`, `FormEntriesPrivacy` is the module `forms` of its access and erasure answers: the
request's subject is looked up both as an identifier and as an address, the latter among the entries of visitors. A
subject that is `guest:` and an address, `guest:ada@example.com`, is a visitor's: only the address is looked up, never the
account whose identifier is that address. Never let a person choose an account identifier that starts with `guest:`.
Exporting gives each entry's form, dates, language and values; erasing deletes the entries and reports the store
`phil_form_entry` as `deleted`, the same report on a second run. The emails and webhooks already sent are outside the
bundle.

With [personal links](forms.md#a-personal-link), the export also lists the person's `invitations`, answered or not: the
form, the moments of the link, the reminders and the entry that answered, never the digest of the link. Erasing deletes
them, whose links open nothing any more, and reports `phil_access_link_invitation` too. They are found by the
recipient's identifier as it was given to `invite()`.

### A visitor whose address is an account's identifier

When the accounts of an application are identified by their email address, a bare address names both the account and the
visitors who typed it. The `EmailGuestSubjects` of `phil/privacy-bundle`, its default, gives the bare address. To keep the
two apart, name your own `GuestSubjects` in `guest_requests.subjects`, which gives `guest:` and the address; first check
the other modules of your application, as some still look up the bare address only.

### Changing the key of the addresses

```yaml
# config/packages/phil_forms.yaml
phil_forms:
    digest_key: '%env(FORMS_DIGEST_KEY)%'
    previous_digest_keys: ['%env(FORMS_OLD_DIGEST_KEY)%']   # newest first, seven at most
```

New entries are kept under `digest_key`; access and erasure requests by address read those kept under the previous keys
too. Keep an old key as long as the longest retention of your forms. `digest_key` is `kernel.secret` by default: changing
that secret changes this key too. Without the old key, a request by address finds nothing of what was kept before, and an
erasure still says it is done.

To drop the old key at once, after a leak for instance, recompute what was kept under it:

```bash
bin/console phil:forms:rekey-addresses           # counts, writes nothing
bin/console phil:forms:rekey-addresses --write
```

Each digest is recomputed from the address the entry holds, sealed or not, and only when the kept digest is that
address's under a key of the configuration. When the command succeeds, remove `previous_digest_keys`. It fails while an
entry is left that no key explains, or whose sealed values do not open: keep the old keys until those entries are
deleted. Deploy the new key everywhere first: a server still on the old one keeps writing under it.

An `EmailDigester` of your own implements `PreviousEmailDigests` as well to do the same.

## The same page sent twice

A person who presses Send twice sends the same page twice, and the browser shows only the second answer. The entry is
kept once, told once, and takes one place: once it is kept, the second request is answered as the first. When the first
is still being kept, or when the values changed since, the page comes back and says it was already sent; it then holds a
new token, and sending it again is a new entry. `Submissions::submit()` takes this key as `sentKey`, from
`SentKeys::of()`, and throws `AlreadySent` when another request kept it meanwhile; the entity manager is then closed.

## Sensitive values

The values of sensitive fields are sealed before the entry is kept. The default sealer is `KeyManagementFieldSealer`,
wired when `sealing.key` names a master key: it uses the envelope encryption of Symfony's KeyManagement component, and
the bundle has no cryptography of its own: a fresh data key wrapped by that master key of the KMS —
the component's default client, or the client `sealing.kms` names —, the value encrypted locally with AES-256-GCM,
the entry's id and the field's name authenticated with it, so that a sealed value copied to another entry or field
does not open. The entry names the sealed fields in `sealed`; a sealed value reads `phs1.<key>.<envelope>`, the
master key's name and the envelope in base64url, so that it opens under the key it was sealed with after `sealing.key`
changes. The envelope's first byte names its format, 3, and its second the algorithm, 1 for this envelope encryption;
both are authenticated with the value, so that a later algorithm comes as a new byte no reader mistakes for this one.
Values of format 2, sealed before 0.4.0-alpha without the algorithm byte, still open.

```yaml
# config/packages/key_management.yaml
key_management:
    clients:
        local: 'sodium://?keys[forms2026]=%env(FORMS_SEALING_KEY)%'

# config/packages/phil_forms.yaml
phil_forms:
    sealing:
        key: forms2026
```

A master key of a local `sodium://` client is 32 random bytes in base64url, kept in an environment variable or the
Symfony secrets vault; an application with a KMS of its own — AWS, Azure, Google Cloud, Vault — declares that client
instead and names one of its master keys. With `sealing.key` set and no KeyManagement component, or no client, the
container stops with a message that says what to change.

```php
$values = $sealedValues->reveal($entry);   // SealedValues: the values as they were sent
```

`SealedValues::reveal()` throws `UnreadableValue` when a value does not open, or when no sealer is installed. The
access answer of `phil/privacy-bundle` gives the values opened; a value that does not open is left out, its field
listed under `unreadable`.

Changing `sealing.key` seals new values under the new master key and does not seal the kept entries again: an old
master key stays in the KMS until the entries sealed under it are purged. While the KMS does not hold the master key
`sealing.key` names, sealing throws the component's `KeyNotFoundException` and the entry is not kept.

### Keeping sensitive values as sent

Without `sealing.key`, and without a `FieldSealer` of the application, no sealer is configured: a form with a
sensitive field is refused with `UnsealedSensitiveField`, its page not built and no entry taken, so that a value
the form calls sensitive never lies in the database in the clear by mistake. An application that accepts that risk
says so:

```yaml
# config/packages/phil_forms.yaml
phil_forms:
    allow_unsealed_sensitive: true
```

> **Warning:** with this option, the values of sensitive fields are kept as sent, readable by anyone who reads the
> database, its backups or its replicas. Set it only for a development environment, or where the database itself is
> encrypted and its access controlled for that purpose; prefer a local `sodium://` client of the KeyManagement
> component, which costs one environment variable.

Sensitive values are never emailed nor posted, sealed or not.

## Times

An entry's times are kept in UTC, and `submittedAt()` and `purgeAfter()` give them in UTC whatever PHP's default time
zone: an export shows the moment the entry came, not that wall clock in the application's zone.

## For how long

Each form keeps its entries a number of days, 1 to 3650, 365 by default: the time their purpose needs, as Québec's
Law 25 and the GDPR ask, and no longer. An entry's deletion date is set when it comes, so shortening a form's
retention leaves the entries already kept as they were.

## Deleting

```sh
bin/console phil:forms:purge --batch=500
```

The command deletes the entries whose time is over, a batch at a time until none is left; run it every night by
cron or a schedule. `Retention::purge($limit)` does the same from code. Removing a form through the repository
removes its entries and its counts of places with it; an entry removed gives back the places it took.

The command also deletes the invitations of the personal links: with the entry that answered them, or, without an
answer, once the link has expired. From code, `Retention::purgeLinks($limit)` deletes the expired ones. The counts that
`phil/access-links` gives go down accordingly. A form removed leaves its invitations until they expire; once
`links.keys` is emptied, nothing purges them any more: empty the two tables of `phil/access-links`, or keep the keys
until the last link has expired.

## Attached files

The bundle takes no upload. An application that takes one keeps the file where it wants and attaches its reference to
the entry; the file then leaves with the entry, whatever removes it — the purge, an erasure request, the removal of the
entry or of its form:

```php
$repository->save($entry);
$attachments->attach($entry, 'uploads/3f1c.pdf');   // EntryAttachments
$attachments->of($entry);                           // ['uploads/3f1c.pdf']
```

The application says how a file is deleted, with a service aliased as `AttachmentStore`; without one, `attach()` refuses
the file. A reference is personal data when it holds the name of the file: prefer a random one.

The files are deleted after the database let the entry go, never before: a transaction rolled back keeps both. A file
whose deletion failed, or whose entry was removed inside a transaction of the application's own, stays listed, and the
next `phil:forms:purge` tries again; the command fails, with the number of files left, until none is.
