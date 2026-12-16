# Signals

An assessment reads one `Submission`, runs every signal of the `FraudAssessor` on it, adds up the weights of what they
find, and lets the `Policy` decide. This document describes each part.

## The submission

`Submission::order()` and `Submission::signUp()` take the facts by name; every fact is optional, and a signal whose
facts are missing finds nothing.

| Fact | Order | Sign-up | Checked |
|---|---|---|---|
| `email` | yes | yes | `local@domain`, no space, 254 characters at most |
| `ip` | yes | yes | an IPv4 or IPv6 address |
| `declaredCountry`, `ipCountry` | yes | yes | ISO 3166-1 alpha-2, in any case |
| `billingCountry`, `shippingCountry`, `cardCountry` | yes | no | ISO 3166-1 alpha-2, in any case |
| `shippingAddress` | yes | no | 1 000 characters at most |
| `paymentFingerprint` | yes | no | 255 characters at most, as the payment provider gives it |
| `cardAttempts` | yes | no | 0 to 1 000, the successful attempt included |

The facts are trimmed, a blank fact is unknown, and a malformed one is refused with `InvalidSubmission`, whose message
names the fact and never its value. The package does not geolocate: `ipCountry` comes from the application, as does
`cardCountry` from the payment provider.

## The signals

Each signal has a stable name, unique in its assessor, and a weight from 1 to 100.

| Signal | Name | Finds |
|---|---|---|
| `CountryMismatch($first, $second, $weight)` | `country.<first>-<second>` | the two countries known and different, such as the billing and shipping countries, or the IP country and the declared one |
| `CardAttempts($threshold, $weight)` | `card.attempts` | `threshold` card attempts or more on the order, from 2 to 1 000 |
| `Velocity($key, $digester, $store, $limit, $windowSeconds, $weight)` | `velocity.<key>` | more than `limit` submissions sharing the fact within the window, from 1 second to 30 days |
| `ListedIp($list, $ranges, $weight)` | `ip.<list>` | the IP address on the list |
| `ListedEmailDomain($list, $domains, $weight)` | `email.<list>` | the domain of the email address, or one of its parents, on the list |

A finding carries the name of its signal, a stable `reason` code (`country.mismatch`, `card.attempts`,
`velocity.exceeded`, `ip.listed`, `email.domain-listed`), the reason in an English sentence, the `parameters` the
sentence names, for a translation, and its weight. A finding never holds the email address, the postal address or the
IP address: it may be logged, shown on a review screen or kept beside the order.

### Velocity

`Velocity` counts submissions by `VelocityKey`: `Email`, `ShippingAddress`, `IpNetwork` or `PaymentFingerprint`. Every
submission that holds the fact is counted, found or not, and the count of its window is compared with the limit. A
window opens at the first submission under a key and lasts its seconds.

The fact is normalized, then turned into a keyed digest by `Digester`, and only the digest reaches the store:

- an email address is lowercased and loses the `+tag` of its local part, so `Ana+shop@Example.org` counts as
  `ana@example.org`;
- a shipping address is lowercased and every run of spaces and punctuation becomes one space, so `12, Rue  Ste-Anne`
  counts as `12 rue ste anne`;
- an IP address counts by its network: its /24 in IPv4, its /64 in IPv6, an IPv4-mapped address as its IPv4 form;
- a payment fingerprint is taken as the provider gives it.

The digest is an HMAC-SHA256 under a key derived from the application's secret by `hash_hkdf()`, under the label
`phil_fraud_signals.velocity`, and prefixed with the kind of fact. The secret holds at least 32 bytes; nobody without it
can test a guess against a stored digest, and a digest made here never matches one made with the same secret for
another use.

## The score and the decision

The weights of the counted findings add up to the `score`, 100 at most. `Policy::of()` turns it into a `Decision`:

| Score | Decision |
|---|---|
| below `review` (30 by default) | `Accept`: the submission goes on |
| from `review` | `Review`: it goes on, and a person looks at it afterwards |
| from `hold` (70 by default) | `Hold`: it waits for a person before it goes on |

`review` is 1 to 100 and `hold` from `review` to 100; they may be equal, for a policy that only accepts or holds. The
`Assessment` gives the `decision`, the `score`, the `findings` in the order of the signals, `reasons()` in English
sentences and `signals()`, the names of the signals that found something.

## Observation

A policy observes before it holds anyone, as the `observe` option of a rate limiter counts before it refuses:

- `Policy::of(observe: true)`: every signal runs and counts as usual, every finding is marked `observed`, and the
  decision stays `Accept`;
- `Policy::of(observing: ['ip.tor'])`: those signals only are observed, while the others decide. A name no signal bears
  is refused when the assessor is built, so a misspelt name never leaves a signal enforced by mistake.

The assessment keeps what enforcement would decide in `wouldBe`, and the score of every finding in `observedScore`;
`isObserved()` says whether observation spared the submission. When it did, the assessor logs a warning through its
PSR-3 logger, naming the kind of submission, the observed signals and the two decisions — never a fact of the
submission. The reasons of the observed findings come after the counted ones, marked `(observed)`.

## The lists

The package distributes no list. The application downloads each one under its licence — the exit nodes of Tor, the
networks of hosting providers and VPNs, disposable email services —, keeps its text, refreshes it on its own schedule,
and reads it once per worker:

- `IpRangeList::fromText()` reads one IPv4 or IPv6 address, or CIDR network, per line, as its first word; `#` and `;`
  start a comment. The networks are merged and sorted, so a lookup is a binary search whatever the length of the list.
  The host bits of a network are ignored, and an IPv4-mapped network of /96 or longer is read as the IPv4 network it
  maps. 4 MiB and 200 000 ranges at most; a second argument lowers the bound of the ranges.
- `DomainList::fromText()` reads one ASCII domain per line, an internationalized one in its `xn--` form; `#` starts a
  comment. A domain covers its subdomains. 4 MiB, 200 000 domains and 253 characters per domain at most; a second
  argument lowers the bound of the domains.

A line that holds neither is refused with `InvalidList`, which names it in `$listLine`, so a list that changed its
format is noticed instead of read as empty. An address on a Tor or VPN list is often a person protecting their
privacy: such a signal weighs little on its own, and is a good first candidate for `observing`.
