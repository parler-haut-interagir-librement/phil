# Documents

## Headers

Every answer carries `X-Robots-Tag: noindex`: the documents are for software, not for search results. A successful
answer whose document sets no `max-age` and no `no-store` of its own is `public` with a `max-age` of `cache_max_age`
and carries a hash of its body as `ETag`; a request that holds it gets a `304`. Errors and redirects keep Symfony's
`private, no-cache`. The routes are stateless and no document sets a cookie.

| Document | Media type | CORS |
|---|---|---|
| `security.txt` | `text/plain; charset=utf-8` | no |
| `mta-sts.txt` | `text/plain; charset=utf-8` | no |
| `change-password` | a `302` | no |
| `webfinger` | `application/jrd+json` | `*`, errors included |
| `nodeinfo` | `application/json` | `*` |
| NodeInfo 2.1 | `application/json; profile="http://nodeinfo.diaspora.software/ns/schema/2.1#"` | `*` |
| `did.json` | `application/did+ld+json` with an `@context`, else `application/did+json` | `*` |
| `did-configuration.json` | `application/json` | `*` |
| `atproto-did` | `text/plain; charset=utf-8` | `*` |
| `apple-app-site-association` | `application/json` | no |
| `assetlinks.json` | `application/json` | no |
| `documents` | `content_type` | `cors` |

## security.txt

RFC 9116. The comments of `security_txt.comments` first, each after a `#`; then the fields in the order of the RFC,
one per line, `Contact` first, `Expires` in UTC, `Preferred-Languages` on one line; then the fields the IANA registry
adds to the RFC, `CSAF` and `Bug-Bounty`:

```text
# Report a flaw to us before you publish it.
Contact: mailto:security@example.com
Expires: 2027-06-30T00:00:00Z
Preferred-Languages: fr, en
Canonical: https://example.com/.well-known/security.txt
CSAF: https://example.com/.well-known/csaf/provider-metadata.json
Bug-Bounty: False
```

### The fields of the IANA registry

The registry of security.txt fields, last updated on 2026-03-07, holds ten fields; the bundle writes each of them, and
`SecurityTxt::FIELDS` lists them. A test compares that list with the registry and fails when a field is missing.

| Field | Option | Times | Source |
|---|---|---|---|
| `Acknowledgments` | `acknowledgments` | any | RFC 9116 |
| `Canonical` | `canonical` | any | RFC 9116 |
| `Contact` | `contact` | one or more | RFC 9116 |
| `CSAF` | `csaf` | any | OASIS CSAF 2.0: the `provider-metadata.json` of the site's security advisories |
| `Expires` | `expires` | once | RFC 9116 |
| `Encryption` | `encryption` | any | RFC 9116 |
| `Hiring` | `hiring` | any | RFC 9116 |
| `Policy` | `policy` | any | RFC 9116 |
| `Preferred-Languages` | `preferred_languages` | at most once | RFC 9116 |
| `Bug-Bounty` | `bug_bounty` | at most once | CERT Guide to Coordinated Vulnerability Disclosure: `True` when reporters may be paid, `False` when they cannot |

The text is written when the container is built. RFC 9116 recommends an OpenPGP cleartext signature: the bundle holds
no key, and the application signs the text with the `SecurityTxtSigner` it names in `security_txt.signer`. The comments
are part of that text, so they come before the signature and are signed with the fields.

### The expiry as a health check

With phil/monitoring-bundle installed, the bundle registers `SecurityTxtExpiryCheck`, the `security_txt` check of the
site's health, tagged `phil_monitoring.health_check`. It reads the `Expires` of the file on the `clock` service:

| Time left | Status | Summary |
|---|---|---|
| More than `security_txt.expiry_warning_days` days | up | `Expires on 2027-06-30T00:00:00+00:00.` |
| That many days or fewer | degraded | `The security.txt expires on 2027-06-30T00:00:00+00:00, in 12 days.` |
| None | down | `The security.txt expired on 2027-06-30T00:00:00+00:00.` |

The days left are rounded up. A container kept running past the date thus fails the check, and the readiness of the
site with it, instead of serving a file that has expired. Without phil/monitoring-bundle, no check is registered.

## mta-sts.txt

RFC 8461. The MTA-STS policy of the mail domain: the mail servers that send to it must reach its MX hosts over TLS
with a valid certificate (`enforce`), only report when they cannot (`testing`), or forget the policy (`none`). The
lines end with CRLF, as the RFC writes them:

```text
version: STSv1
mode: enforce
mx: mail.example.com
mx: *.example.net
max_age: 604800
```

Senders fetch the policy at `https://mta-sts.<domain>/.well-known/mta-sts.txt`, without following a redirect: the site
that turns `mta_sts` on answers on that host, with a certificate valid for it. They fetch it only when the domain
publishes a `_mta-sts` TXT record, `v=STSv1; id=…`, whose `id` changes each time the policy does; the bundle serves the
file, the DNS stays the domain's own. phil/mail-auth-check verifies the records of a sender.


The W3C's well-known URL for changing passwords: a `302` to the route or URL of the configuration, so that password
managers send their users to the right page.

## gpc.json

The W3C's Global Privacy Control lets a site say, at `/.well-known/gpc.json`, that it honours the `Sec-GPC` signal
browsers send:

```json
{"gpc":true,"lastUpdate":"2026-11-21"}
```

The document is served as `application/json`, with CORS, only while the kernel registers phil/privacy-bundle, which
refuses every optional category of consent to a browser that sends the signal; the bundle detects it among the
bundles of the kernel, and does not require it. `lastUpdate` is `gpc.last_update` of the configuration: change it when
what the site does with the signal changes. A site that honours the signal some other way serves its own document with
`documents`.

## tdmrep.json

The TDMRep protocol (W3C community group, final report of 2024-05-10) lets a rights holder say, at
`/.well-known/tdmrep.json`, whether the text and data mining of its content is reserved, as article 4 of the EU
directive 2019/790 allows, AI training among it, and under which policy mining may be licensed:

```json
[{"location":"/images/free/*","tdm-reservation":0},{"location":"/","tdm-reservation":1,"tdm-policy":"https://example.com/policies/tdm.json"}]
```

The rules come from `tdmrep.rules`, in their order: an agent applies the first whose `location` matches the path of a
resource, so the most specific come first; a path no rule matches is neither reserved nor free. Each rule is checked
when the container is built: a location that is not a path pattern, a policy that is not an `https://` URL or given to a
rule that reserves nothing, and two rules of one location, which agents would never both apply, are refused. The
document is served as `application/json`, with CORS.

The `tdm-reservation` and `tdm-policy` headers of a response, and the `<meta>` elements of a page, prevail over the file
for that resource; phil/licensing-bundle writes them for each work that declares its own reservation.

## WebFinger

RFC 7033: see [WebFinger](webfinger.md).

## NodeInfo

`/.well-known/nodeinfo` links to the 2.1 document by its absolute URL, generated by the router:

```json
{"links":[{"rel":"http://nodeinfo.diaspora.software/ns/schema/2.1","href":"https://example.com/nodeinfo/2.1"}]}
```

The 2.1 document holds the version, the software, the protocols, the services, `openRegistrations`, the usage — the
counts the provider tells, none by default — and the metadata. The provider is asked on each request.

## did.json and did-configuration.json

`did.json` is the DID document of the site's `did:web` identifier, as given. `did-configuration.json` follows the DIF
Well Known DID Configuration: its `@context` and `linked_dids`, the domain linkage credentials of the configuration in
their order, then those of the files. The bundle serves both as given and verifies no signature.

## atproto-did

The AT Protocol proves a handle by its domain: the DID, as plain text without a line break. The configuration names
the site's own DID and the DID of other hosts; the host of the request picks it, in lowercase, else the site's; a host
with neither is a `404`.

## apple-app-site-association and assetlinks.json

Served at their exact address, without a redirect and as `application/json`, as iOS and Android require. The Android
statements are those of `android_apps` — `relation` and an `android_app` target —, then `statements` as given.

## Fixed documents

Each entry of `documents` is served at its path with its media type, from a string or from a file read when the
container is built.
