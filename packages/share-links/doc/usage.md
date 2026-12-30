# Usage

## Setting up

```php
$links = new ShareLinks(
    links: $linkStore,
    visits: $visitStore,
    salts: $dailySalts,
    tokens: new TokenHasher($secret),
    hierarchy: $hierarchy,
    policy: $sharingPolicy,
    listener: $thresholdListener,
);
```

The secret holds at least 32 bytes and stays the same: the tokens are looked up by their hash under it, so a new
secret closes every link. `hierarchy`, `policy` and `listener` are optional; without them a link opens its own resource
only, sharing is never turned off, and the alerts are recorded without anyone being told. `defaultLifetime` changes
the 30 days a link lasts when its owner gives no expiry.

## Creating a link

```php
$issued = $links->create(
    id: 'l-1',
    label: 'Press, morning daily',
    resource: new SharedResource('document', '42'),
    createdBy: 'owner',
    now: $now,
);
```

`$issued->token` is the only copy of the token: show the address to the owner once, then forget it. Put the token in
the path, `/s/{token}`, never in the query string. The link keeps only `tokenHash`.

The label names who receives the link, for the page that lists them. The resource is the application's own type, a
lowercase name, and identifier.

| Argument | Effect |
|---|---|
| `expiresAt` | When the link stops opening; 30 days after its creation by default |
| `neverExpires: true` | A link without expiry, asked for explicitly; it cannot be given with `expiresAt` |
| `password` | A password the visitor types, kept only as its hash; never empty, 4096 bytes at most |
| `includeDescendants: true` | The link opens the resource and every resource below it |
| `alertThreshold` | The number of openings past which the owner is told, once |

`create()` throws `SharingRefused` when sharing is turned off for the resource or a container above it, and
`InvalidShareLink` when the id is taken or an argument breaks its rule.

## Opening a link

```php
$opening = $links->open($token, $requested, $now, password: $typedPassword, visitor: new Visitor($ip, $userAgent));

if (!$opening->isGranted()) {
    return match ($opening->refusal) {
        Refusal::PasswordRequired, Refusal::WrongPassword => $this->askForThePassword($opening->link),
        Refusal::Expired, Refusal::Revoked => $this->linkClosed(),
        default => $this->notFound(),
    };
}
```

The checks run in this order: the token, the revocation, the expiry, the password, the policy, then the scope. A
visitor without the password therefore learns neither what the link covers nor whether sharing was turned off. A
refused opening keeps the link when one was found, so a page can say that it expired or ask for its password; an
unknown token gives no link.

The password is checked whole, whatever its length. When the settings of its hash changed, an opening with the right
password renews the hash, if the store implements `Contract\RenewsPasswordHash`.

Slow the password guesses down before calling `open()`, with a rate limiter keyed by the link and the address. Send
the headers of `ResponseHeaders::HEADERS` with every page a link opens: they keep it out of search engines and shared
caches, and stop the browser from sending the token to the links of the page.

Publishing a resource changes nothing the library reads: a link made for a draft still opens it once it is live.

## Subtrees and containers

A link with `includeDescendants` opens any resource whose ancestors, as `Contract\Hierarchy` gives them, include the
link's resource. A resource above it, or beside it, is `OutsideScope`.

`Contract\SharingPolicy` is asked about the requested resource and each of its ancestors. When it refuses one, the
link answers `SharingDisabled`; once the container shares again, its links open again, untouched.

## Visits and alerts

Only a granted opening with a `Visitor` is counted: pass none for the images or files of a page already counted. The
fingerprint is an HMAC of the link, the address and the user agent under the salt of the UTC day; neither value is
kept. `visits()` gives the total and the distinct visitors of each day added up: a visitor who comes back on another
day counts again, because the salt that would tell them apart is gone.

When the total reaches `alertThreshold`, the link records `alertedAt` and `Contract\ThresholdListener` is told, once.
A link without threshold is never alerted.

## Revoking and listing

```php
$links->revoke('l-1', revokedBy: 'owner', now: $now);
$links->linksFor(new SharedResource('document', '42'));
$links->visits('l-1');
```

A link already revoked keeps its first revocation. An opening counted at the same moment does not undo it, if the store
implements `Contract\MarksShareLinks`. `linksFor()` lists the links of the resource in any state, for the page that
manages them, with `visits()` beside each.
