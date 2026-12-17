# Contracts

## Templates and drafts

A template is one version of a contract's text, configured under `phil_contracts.templates`. Its fields are written
`{{ name }}`: a name starts with a letter, then up to 63 letters, digits, `_` or `.`. `Contracts::draft()` fills every
field in one pass — a value that looks like a field stays as written — and refuses a draft that misses one.

Each value is escaped for the template's format, so that it never adds markup:

| Format | A value `<b>Ada & Co</b>` becomes |
|---|---|
| `text` | `<b>Ada & Co</b>`, as given. |
| `html` | `&lt;b&gt;Ada &amp; Co&lt;/b&gt;`. |
| `markdown` | `\<b\>Ada \& Co\</b\>`: every ASCII punctuation sign CommonMark reads is backslash-escaped. |

The draft keeps its document, the document's SHA-256, the template's code and version, its signing order, its deadline
and its term: a template changed or raised to a new version never changes a contract already drafted. A draft with a
mistake is left as it is and a new one drafted.

The draft names one signer for each role of the template, no more, no fewer: their name, their email address, and the
application's identifier of them when they have an account.

## Statuses

`Contract::statusAt()` computes the status at any instant from the contract's dates:

| Status | When |
|---|---|
| `draft` | Not sent yet. |
| `sent` | Sent, before its deadline, awaiting a signature. |
| `declined` | A signer declined. |
| `expired` | Its deadline passed before every signature. |
| `in_force` | Every signer signed, and its term has not ended. |
| `ended` | Past the end of its term. |
| `terminated` | Withdrawn before every signature, or terminated while in force. |

## Signing links

`Contracts::send()` fixes the deadline — the signing days after sending — and asks the first signers: the first role in
a sequential order, every role in a parallel one. In a sequential order, each signature asks the next signer.

Each request dispatches `SignatureRequested` with a token of 256 random bits, in unpadded base64url. The bundle keeps
its SHA-256 only, so its tables open no link; the event is the only place the token can be read. The application's
listener mails it in a link to its own signing page, and never logs nor stores it.

The signing page:

1. calls `Contracts::open($token, $now)`, which returns the contract and the signer, and writes the first opening in the
   journal;
2. shows `Contract::$document`, and sends back `Contract::$documentHash` with the form;
3. calls `Contracts::sign($token, $typedName, $documentHash, Evidence::of($request->getClientIp(), $userAgent), $now)`,
   or `Contracts::decline($token, $reason, $evidence, $now)`.

A signature whose hash is not the contract's is refused: the signer signs the document they were shown. A link signs
once; a refusal, a withdrawal or the recorded expiry closes every link of the contract. A token that is malformed,
used, replaced or closed is refused alike, without saying which.

The browser's name is cut at 512 bytes, on a character boundary; an address that is not an IP address is refused.

## Reminders, expiry and the daily command

`phil:contracts:follow-up`, run once a day, does three things, each for a batch at most:

- records the expiry of each contract past its deadline, once, and dispatches `ContractExpired`;
- sends each signer who has held a link for `reminders.every_days` a new one, which replaces the previous one:
  `SignatureRequested` with `reminder` set;
- tells each contract in force whose end falls within `reminders.ending_days` that it ends, once per end:
  `ContractEnding`. A renewal moves the end, and the next reminder is due again.

`Contracts::remind()` sends a new link at any time, when a signer lost theirs.

## Term, renewal and termination

A contract with a term ends `term_months` after its last signature. `Contracts::renew()` moves the end of a contract in
force by the template's term, or by the months given, from its current end: a renewal before the end keeps the
contract continuous. A contract without a term never ends and is not renewed.

`Contracts::terminate()` withdraws a contract awaiting signatures, or terminates one in force, for a reason of 1 to 255
characters kept in the journal.

## The journal and the certificate of completion

Every step writes a line in the contract's journal, numbered from 1 and never changed: drafted, sent, requested (with
`reminder` for a reminder), opened, signed, declined (with its reason), completed, expired, terminated (with its
reason), renewed (with the new end).

`Contracts::certificate()` gives the certificate of a signed contract: the document's SHA-256, each signer with the name
they typed, the hash they signed, the date, the IP address and the browser, then the journal. `toArray()` gives it as
data, `toText()` as plain text to print after the document — with phil/paged-media for a PDF, for instance. Anyone
holding the document checks it against the hash.

## What it is not

The certificate records what happened on the site that keeps it. A signature this way is a simple electronic signature:
neither a qualified electronic signature nor a signature by the site's certificate. Whether a contract signed this way
binds its parties depends on the law that governs it, which the bundle does not assess; it is no legal advice.

## Personal data

The signers' names, addresses, typed names, IP addresses and browsers are personal data. With phil/privacy-bundle, an
access request for an identifier exports the contracts it is the party to and the signatures it gave or refused. The
links are left out: only their hash is kept, and it says nothing of the person.
