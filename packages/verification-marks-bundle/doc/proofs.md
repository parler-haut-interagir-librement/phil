# Proofs

## A link

A member gives the address of a page of their site. The bundle reads it through phil/safe-http, as HTML, and the library
looks there for a link to the member's profile address with `rel="me"`, the way Mastodon confirms a link. Found, the
mark says the site is the member's; not found, the form says so and nothing is kept.

## A domain

A member asks to prove a domain and gets a value, `verification-mark=…`, that waits seven days. They publish it in a
TXT record of `_verification-mark.<domain>`, or in the file `https://<domain>/.well-known/verification-mark.txt`, then
ask the bundle to check. The records are read first; the file only when no record holds the value. A value found in
either proves the domain, and the challenge ends.

## This site's own domain

Another site of verification marks proves this site's domain the same way: it gives a value, which this site serves.
With phil/well-known-bundle registered and `well_known` on, the file `/.well-known/<name>.txt` holds one line
`<name>=<token>` per token of the configuration — those of the host asked for under `well_known.hosts`, else those of
`well_known.tokens` — and answers 404 when there is none. The file serves only the configuration: a member who proves
a domain here publishes the value on that domain, never through this file, so no member can prove this site's domain
by starting a challenge.

```yaml
phil_verification_marks:
    well_known:
        enabled: true
        tokens: ['0123456789abcdef0123456789abcdef']
```

## What refuses a read

A read that fails is not a proof missing: the page says the site or the domain could not be read, and nothing changes.

| Read | Taken as |
|---|---|
| An address phil/safe-http refuses: private, loopback, reserved, not HTTP | Unreadable |
| A host that does not answer in time, or too many redirects | Unreadable |
| A TXT lookup that fails | Unreadable |
| An answer other than 2xx, or a page that is not HTML | No proof: read, and empty |
| A page longer than `http.max_bytes` | Read up to the limit |
| A domain whose records and file were read and do not hold the value | No proof |

A domain whose records could not be read, and whose file does not hold the value, is unreadable rather than unproven:
the value may be in the records.

## The rechecks

A round first removes the domain challenges whose expiry has passed, then takes the links and domains whose last check
is older than `recheck.after`, the oldest first, at most `recheck.batch`, and reads each again. A proof still there
keeps its mark and its check is dated; a proof gone revokes the mark with the library's reason, and `MarkRevoked` goes
out.

A proof that cannot be read changes nothing until `recheck.grace` has passed beyond the period: a site down for a
night keeps its mark, a site gone for weeks loses it. The command prints the round:

```text
100 marks checked: 97 confirmed, 1 revoked, 2 unreachable; 3 expired domain challenges removed.
```

A mark still unreadable stays due, and the next round reads it first: a round of many unreadable sites checks fewer
others, which a larger batch or a shorter period makes up for.
