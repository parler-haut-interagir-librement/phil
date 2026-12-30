# Pages

## The address of a link

With `pages`, the bundle serves two routes, under the prefix the application gives them:

| Route | Path | What it does |
|---|---|---|
| `phil_share_links_open` | `GET, HEAD, POST /{address}` | The resource of the link. |
| `phil_share_links_open_descendant` | `GET, HEAD, POST /{address}/{type}/{id}` | A resource below it, when the link covers its descendants. |

The `address` is the token, 43 characters of base64url, after an optional readable prefix and a dot:
`/s/press-kit.{token}`. The prefix only decorates the address; only the token opens the link: any prefix, or none,
opens the same link, and no prefix opens a link without its token. The token stays in the path, never in the query
string that logs and analytics keep.

Once the link opens the resource, the bundle calls the application's `SharedPages::show()` with the request, the link,
the resource asked for and the address, and sends the response it returns. Links on that page to the resources below
it go to `phil_share_links_open_descendant` with the same `address`. A GET counts a visit; a HEAD does not.

| The link | The answer |
|---|---|
| Opens the resource | The application's page, 200 |
| Unknown, outside its scope, or its sharing turned off | `refused.html.twig`, 404, the same for the three |
| Revoked or expired | `refused.html.twig`, 410 |
| Protected, without its password | `password.html.twig`, 200 |
| Protected, with a wrong password | `password.html.twig` with its error, 422 |
| Protected, posted without the CSRF token of the form | `password.html.twig` with its error, 403, not counted as a try |
| Protected, past five tries in 15 minutes from one address | `password.html.twig` with its error, 429 and `Retry-After` |

## The password

The password form posts to the same address. A try is counted against the rate limiter by link and client address,
before the password is checked. A right password is kept sealed with XSalsa20-Poly1305 in the cookie `phil_share_link`,
scoped to the path of the link, `HttpOnly`, `SameSite=Lax`, `Secure` over HTTPS, and ended with the session of the
browser; the answer is a 303 to the same address, whose GET counts the visit. Each page reads the cookie back and
checks the password again, so a revoked or expired link stays closed. The password is checked whole, whatever its
length, up to 4096 bytes.

The form carries the CSRF token `phil_share_links_password`, kept in the session: a post without it is refused with a
403 before it counts as a try. With `Referrer-Policy: no-referrer` a browser sends `Origin: null` on a POST, so leave
this token out of `framework.csrf_protection.stateless_token_ids`, whose check reads the origin. The pages need
FrameworkBundle's `csrf_protection` and a session.

The cookie follows the address the password was typed at: the same link opened under another readable prefix asks for
its password again.

## The subscriptions

With `subscriptions`, a reader follows the changes of what a link shares by email, without an account, with a double
opt-in. The routes of `config/routes/subscriptions.php` go under the prefix of the pages:

| Route | Path | What it does |
|---|---|---|
| `phil_share_links_subscribe` | `GET, POST /{address}/subscribe` | The form of a shared page: an email address. |
| `phil_share_links_subscription_confirm` | `GET, POST /subscription/{token}` | The confirmation, from the link of its email. |
| `phil_share_links_subscription_stop` | `GET, POST /subscription/{token}/stop` | The unsubscription, from the link of each change. |

Link to the form from the application's page with the `address` `SharedPages::show()` receives:
`path('phil_share_links_subscribe', {address: address})`. The form opens for whoever the link opens for: a protected
link sends its visitor to its password first, a revoked or expired one answers 410, and an unknown one 404.

- The address is checked by `phil/email-address`, then gets the email of its confirmation, in the language of the page,
  with a link that works two days. Until it is followed, the address receives nothing else. Every valid address gets
  the same answer, subscribed or not, so a stranger learns nothing of who reads.
- Each form carries the CSRF token `phil_share_links_subscription`, kept in the session, and a GET never changes a
  subscription: a mail scanner that follows the links confirms nothing. The requests are counted against the rate
  limiter `phil_share_links_subscription`, five an hour by link and client address, and five an hour by link and email
  address.
- The application announces a change with `Subscriptions::changed($resource, $summary)`, from a controller, a listener
  or a scheduled digest. Each confirmed reader of a link that shares the resource gets an email with the summary, the
  address of the page and the link to stop; a link that covers its descendants is told of a change below it. A
  revoked or expired link, or a resource whose sharing is turned off, tells no one.
- Each change carries `List-Unsubscribe` and `List-Unsubscribe-Post` (RFC 8058): a mailbox unsubscribes in one click
  by posting `List-Unsubscribe=One-Click`, without a session; the token of the subscription in the path is the secret.

The emails are plain text, sent by Symfony Mailer from `subscriptions.sender`. They link to absolute addresses on
`subscriptions.public_origin`, whatever host the request named; without it, on the router's host: the request's,
which `framework.trusted_hosts` must then bound, or, from a command or a worker, the router's `default_uri`. The
token of a subscription is kept as its keyed hash; the token and the address of the link are kept sealed with
XSalsa20-Poly1305 under a key derived from `secret`, since each email gives them back.

## The headers of a shared page

Every response of the bundle's routes, the application's page included, is sent:

| Header | Value | Why |
|---|---|---|
| `Cache-Control` | `no-store, private` | No shared cache keeps a private page. |
| `Referrer-Policy` | `no-referrer` | No link out of the page carries the token to another site. |
| `X-Robots-Tag` | `noindex, nofollow` | No search engine lists the page. |

## The management page

With `management`, the bundle serves three routes, behind the application's firewall:

| Route | Path | What it does |
|---|---|---|
| `phil_share_links_manage` | `GET /{type}/{id}` | The links of a resource: name, state, expiry, openings and visitors, and the form of a new link. |
| `phil_share_links_manage_create` | `POST /{type}/{id}` | Creates a link and shows its address, once. |
| `phil_share_links_manage_revoke` | `POST /{type}/{id}/links/{link}/revoke` | Revokes a link of the resource, then returns to the list. |

The application's voter decides who manages the links of a resource: the bundle asks for the attribute
`PHIL_SHARE_LINKS_MANAGE` on the `Phil\ShareLinks\SharedResource`, and answers 403 to anybody else or to nobody signed
in. The user's identifier is kept as the creator and the revoker of the links. Each POST carries the CSRF token
`phil_share_links_manage`.

The form of a new link takes its name; its last day, in the application's time zone, or none for the default
lifetime, or a link that never expires; a password; whether it covers what the resource holds; a number of openings
past which the owner is told; and a readable prefix. The token is shown once in the address of the answer and kept
nowhere: a lost address is revoked and replaced.

## The alert

Past its alert threshold, a link dispatches `Phil\ShareLinksBundle\Application\Event\ShareLinkThresholdReached` once,
with the link and its visits. The application's listener tells the owner, `$event->link->createdBy`, for instance with
phil/notifications-bundle.

## The templates

Each template lives under `@PhilShareLinks/`, which the application overrides in
`templates/bundles/PhilShareLinksBundle/`, or extends its own layout with `layout`:

| Template | What it shows |
|---|---|
| `layout.html.twig` | The page the others extend: `noindex`, `no-referrer`, no script and no stylesheet of a third party. |
| `password.html.twig` | The password form, and its error. |
| `refused.html.twig` | Why a link does not open. |
| `manage/index.html.twig` | The links of a resource and the form of a new one. |
| `manage/created.html.twig` | The address of a new link, shown once. |
| `subscription/form.html.twig` | The forms of a subscription: subscribing, confirming, stopping. |
| `subscription/message.html.twig` | What became of a subscription. |
| `subscription/confirmation.txt.twig`, `subscription/change.txt.twig` | The text of its two emails, and their subjects in `*.subject.txt.twig`. |

Their text is in the catalog `phil_share_links`, in English and in French.

## A shared dashboard

A shared dashboard is a resource like any other: the application names it `dashboard` and its `SharedPages` shows it
read-only.

```php
final class DashboardPages implements SharedPages
{
    public function show(Request $request, ShareLink $link, SharedResource $resource, string $address): Response
    {
        return new Response($this->twig->render('dashboard/shared.html.twig', ['dashboard' => $this->dashboards->get($resource->id)]));
    }
}
```
