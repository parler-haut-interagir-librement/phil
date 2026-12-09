# Fetch Metadata

A browser tells the site where each request comes from, in headers no page can write: `Sec-Fetch-Site` (the site
itself, another subdomain, another site, or the user), `Sec-Fetch-Mode` (a navigation, a fetch, a resource) and
`Sec-Fetch-Dest` (a document, an image, a script, an object…). The bundle reads them before the firewall and refuses by
default what another site has no reason to send: a form posted, a fetch, an image or a script loaded from its pages.
A link followed from another site still opens the page.

```yaml
phil_browser_security:
    fetch_metadata:
        enabled: true
        mode: enforce          # enforce answers 403; observe logs and lets through
        same_site: true        # the other subdomains are trusted as the site itself
        exclude_paths:
            - /api             # an API that answers CORS requests from other sites
```

| Request | `Sec-Fetch-Site` | Verdict |
|---|---|---|
| Sent by a client that is no browser, or by a browser too old to say | absent | passes |
| From the site itself, or typed, bookmarked | `same-origin`, `none` | passes |
| From another subdomain | `same-site` | passes, unless `same_site: false` |
| A link followed, a page framed, by `GET` or `HEAD` | `cross-site`, mode `navigate` | passes |
| A form posted, a fetch, an image, a script, an `<object>` or an `<embed>` | `cross-site` | refused |

The method judged is the one the browser sent, never the one a `_method` parameter names. A refused request is answered
with an empty `403 Forbidden` before the firewall reads it, so that a form posted from another site never reaches a
login, a logout or a controller. Each refusal is logged as a warning with the route, the method and the three headers,
never the path, which can carry a token.

## Enforced by default, observed first

`enforce` is the default since 0.3: a site that moves to it, or turns the policy on, can first set `mode: observe`,
which logs each request the policy would refuse and serves it. Read the warnings for a while, put in `exclude_paths` or
in their route the pages other sites rightly reach — a payment provider posting back, an identity provider's
`form_post`, a partner's form, an API with CORS, images others embed —, then remove `mode` to enforce again. The
[upgrade notes](../UPGRADE.md) give the steps from 0.2.

## One route

The `fetch-metadata` name acts before the controller is known, so only a route can change it:

```yaml
oidc_callback:
    path: /login/oidc
    defaults:
        _browser_security:
            remove: [fetch-metadata]     # or replace: { fetch-metadata: observe } to watch it alone
```

## What Symfony does already

The CSRF protection of Symfony checks a token, or the `Origin` and `Sec-Fetch-Site` of a form when the token is
stateless; it covers the forms it protects. The Fetch Metadata policy covers every route at once, the reads included:
an image or a JSON response another site loads with the user's cookies.
