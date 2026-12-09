# Legal framework

What the counters are under privacy law, and the two things the application still has to do: read the client address
from its trusted proxies, and never publish a counter that small-number suppression has not passed over.

## What the bundle keeps

One counter per site, per UTC day, per metric and per value of a declared dimension ([counters.md](counters.md)). No
account identifier, no IP address, no cookie, no device identifier, and no unique visitor. The only trace of the client
address is the digest the rate limiter keys on, under a salt forgotten at the end of its period, kept in the limiter's
cache for the window of its budget and never written beside a counter ([rate-limiting.md](rate-limiting.md)).

## Québec: the counters are not anonymized information

Section 23 of the *Act respecting the protection of personal information in the private sector* (chapter P-39.1) and
the *Regulation respecting the anonymization of personal information* (chapter A-2.1, r. 0.1) govern personal
information a business anonymizes to keep using it once its purposes are achieved: purposes set beforehand, a
qualified person, an analysis of the re-identification risks, periodic reassessments and a register.

The counters do not fall under them, because nothing personal is collected to make them: the bundle aggregates at
collection, from a request it does not keep, and no visitor record ever exists to be anonymized. There is no register
of anonymizations to keep for them. The same holds under the GDPR, where aggregate statistics that relate to no
identified or identifiable person are not personal data.

That answer holds for the counters as the bundle writes them. A dimension the application declares with values that
name a person — an account, an order number, a free text — would make a counter about that person: keep every
dimension a closed list ([counters.md](counters.md)).

## Publishing counters

On a small site, a counter of one or two points at the person it counts. `CounterStore::counts()` returns the counters
as stored, **not masked**: what a dashboard, a report, a shared view or an export shows passes through
`SmallNumberSuppression` first ([small-number-suppression.md](small-number-suppression.md)). Never publish the raw
answer of `counts()` or `monthlyCounts()`, in a page, an open data set or a file handed to a partner; publish what
`SmallNumberSuppression` shows, at a threshold above the count at which a value designates a person on your smallest
site.

## The client address

The digest is computed from `Request::getClientIp()`, which reads the forwarded headers only from the proxies declared
under `framework.trusted_proxies` and `trusted_headers`. Declare the load balancer or the CDN there. Without it, every
visitor shares the digest of the proxy and the limiter's budget; never read the address from a raw `X-Forwarded-For`
header, whose first entry is whatever the client wrote.

The salt is drawn each UTC day by default (`ForgottenSalt`, [salts](../../ip-anonymizer/doc/salts.md)). Its period
covers the hourly to monthly rotations of other web analytics tools; a longer period links the requests of one client
over more time, for a limiter that needs no more than its window. Keep the default.
