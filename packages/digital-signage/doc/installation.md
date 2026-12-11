# Installation

```sh
composer require phil/digital-signage
```

The package needs PHP 8.5 or later, with the dom, libxml and mbstring extensions, phil/pwa-bundle and an
implementation of psr/clock, such as symfony/clock. Two packages are suggested:

| Package | For |
|---|---|
| phil/shifts | `RosterPosts`, which reads its rosters as posts |
| symfony/mercure | `MercureScreenUpdates`, which tells the screens at once that their content changed |

## The controller

The Stimulus controller `phil--digital-signage--screen` ships under `assets/` and is registered by the Stimulus bundle
with the package's `assets/package.json`. `ScreenPage` writes the element that carries it.

## The screen as an installed site

A screen is the site installed in a browser in kiosk mode. phil/pwa-bundle gives it `display: fullscreen`, and its
service worker keeps the screens' pages: `ScreenPrecache`, tagged by autoconfiguration as a precache provider, adds
them to the precache list, and a `network-first` rule answers them from the network while it is up, from the last copy
while it is down.

```yaml
phil_pwa:
    manifest:
        # ...
        display: fullscreen
    service_worker:
        cache_rules:
            - { prefix: /screens/, strategy: network-first }
```

```yaml
services:
    Phil\DigitalSignage\Pwa\ScreenPrecache:
        arguments: ['@app.screens', '/screens/{id}']   # the application's iterable of screens
```

A page answered with `Cache-Control: private` or `no-store` is never kept by the worker: a screen's page is public to
the screens that show it, or the application protects it otherwise, such as by the network the screens are on.
