# Marks

A mark is about one **account** of the application, a `SubjectRef`: its type, such as `author`, `publisher`,
`organization` or `member`, and its identifier within that type. The account is pointed to, never copied.

## What a mark holds

| Field | What it holds |
|---|---|
| `id` | A ULID the library gives. |
| `subject` | The account. |
| `kind` | One of the five kinds below. |
| `claim` | What is proven: the site address, the domain, the statement, the organization's key (`type:id`), or nothing for a robot. |
| `issuer` | The member who gave the mark, or null when the library checked the proof itself or the application declared it. |
| `issuedAt`, `checkedAt` | When the mark was given, and when its proof was last found. |
| `proof` | The profile address a site links back to, or the token a domain holds. |
| `revokedAt`, `revokedBy`, `revocationReason` | Once revoked: when, by which member (null for the library or the application), and why. |

An account holds one standing mark of each kind and claim at most: giving it again gives the standing one, and for a
link or a domain refreshes its check.

## The kinds and their proofs

| Kind | Proof | Given by |
|---|---|---|
| `Kind::Link` | The page of the site holds an `<a>` or a `<link>` whose `rel` holds `me` and whose `href`, resolved against the page, is the profile. | The library, from the page the application fetched. |
| `Kind::Domain` | The TXT record `_<name>.<domain>`, or a line of the file `https://<domain>/.well-known/<name>.txt`, holds `<name>=<token>`. | The library, from the records and the file the application read. |
| `Kind::Granted` | A verifier confirmed the statement. | A member the policy trusts. |
| `Kind::Membership` | Someone who speaks for the organization recognized the account. | A member the policy lets speak for the organization. |
| `Kind::Automated` | The account is a robot. | The application, or a member the policy trusts. |

Addresses are compared as a browser reads them: scheme and host in lowercase, an international host in its ASCII form,
without the fragment, and without the one slash that may end the path when there is no query. A domain is read in its
ASCII form too, without its final dot; proving `example.org` proves that name only, never `blog.example.org`.

A domain proof starts with `startDomainProof()`, which gives a `DomainChallenge` with a random token of 32 hexadecimal
characters. The account publishes the value within seven days, then asks for `confirmDomain()`. A new start replaces
the pending challenge of the same domain; a confirmed challenge is removed.

## Saying what is proven

A mark never says "verified" alone. The application shows each kind in words: "site confirmed: ana.example", "domain
confirmed: ana.example", "author of the book, confirmed by the editors", "member of the city", "automated account". A
granted statement says what the verifier checked: a statement that is only "verified", "verified account",
"certified" or "official", in English or in French, is refused.

## Who gives and who revokes

The policy, a `Contract\VerifierPolicyInterface`, answers two questions:

- `mayGrant($member, $subject)`: whether the member may grant a mark to the account, declare it automated, or revoke
  such a mark.
- `mayRecognize($member, $organization)`: whether the member speaks for the organization, to recognize its members or
  revoke such a recognition.

The default, `NamedVerifiers`, takes a list of verifiers and, for each organization key, a list of spokespeople. With
nothing named, nobody grants or recognizes, and only links, domains and the robots the application declares are given.

A mark is revoked by `revoke($mark, $reason, $by)`. With a member, that member must be its issuer, a member the policy
trusts to grant to the account, or, for a membership, one who speaks for the organization. Without a member, the
application revokes it on its own authority, such as an account taking its own mark off. A recheck that no longer finds
a link or a domain revokes the mark itself, with `VerificationMarks::LINK_LOST` or `VerificationMarks::DOMAIN_LOST` as
the reason.

## Bounds

| Bound | Value |
|---|---|
| Standing marks per account | 50 (`VerificationMarks::MAX_STANDING_MARKS`) |
| Statement, reason | One line of 1 to 200 characters |
| Member, account identifier | 1 to 191 bytes of printable UTF-8, never an email address |
| Account type | 1 to 32 lowercase letters, digits, `_` or `-`, starting with a letter |
| Web address | 2 048 bytes, absolute `http` or `https` |
| Domain | 253 characters, at least one dot, labels of 1 to 63 characters |
| Page read for a link | Its first 1 MiB and its first 100 links marked `me` |
| Domain proof read | The first 100 TXT records and the first 64 KiB of the file |
| Challenge | Seven days |
| One read of marks or accounts | 1 to 1 000 |

A value out of its bounds is `Exception\InvalidMark`, whose message names the bound, never the value.
