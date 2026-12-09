# Upgrade

[Français](UPGRADE.fr.md)

What changes from one minor version of `phil/browser-security-bundle` to the next, and what an application does about
it. The [changelog](CHANGELOG.md) lists every change.

## From 0.2 to 0.3

### Fetch Metadata is enforced by default

`fetch_metadata.mode` defaults to `enforce`: a request another site sends, other than a navigation by `GET` or `HEAD`,
is answered with `403` before the firewall instead of being logged and served. A form posted, a fetch, an image or a
script loaded from another site stops there. Clients without `Sec-Fetch-Site`, links followed and pages typed or
bookmarked still pass, as in 0.2.

An application that ran 0.2 with the default `observe` mode:

1. Reads the warnings the policy logged, each naming the route, the method and the three `Sec-Fetch-*` headers.
2. Puts in `exclude_paths` the prefixes other sites rightly reach (an API that answers CORS requests, a payment
   provider posting back), or removes the protection on their route:

   ```yaml
   oidc_callback:
       path: /login/oidc
       defaults:
           _browser_security:
               remove: [fetch-metadata]
   ```

3. Deploys 0.3. To keep observing for a while, it sets the old default back until the warnings stop:

   ```yaml
   phil_browser_security:
       fetch_metadata:
           mode: observe
   ```

An application that already set `mode: enforce`, or turned the policy off with `fetch_metadata: false`, has nothing to
change. See [Fetch Metadata](doc/fetch-metadata.md).
