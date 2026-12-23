# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/pwa-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.5-alpha - 2026-12-22

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.1.4-alpha - 2026-12-16

### Security

- The service worker no longer keeps a precached answer meant for one person. Installing used `cache.addAll()`, which
  keeps any success, so a precached path answering with `Cache-Control: private` or `no-store` — a page that reads the
  session, from a `PrecacheProvider` — stayed in the cache for whoever used the device next. Installing now fetches
  the list past the HTTP cache and keeps each answer under the rule of every other request: a success of the site
  itself whose `Cache-Control` has neither `no-store` nor `private`. A failed answer still fails the installation. The
  code of the worker has a new address, so its version changes: once active, the new worker deletes the caches of the
  previous versions, with the private answers they precached.
- Requires `symfony/http-foundation`, `symfony/http-kernel` and `symfony/routing` 8.2.2: the security releases of
  Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`.

## 0.1.3-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/stimulus-bundle`), for its hardening of the requests the components answer; earlier
  versions are no longer accepted.

## 0.1.2-alpha - 2026-11-25

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.

## 0.1.1-alpha - 2026-11-24

### Changed

- The Node tests resolve `@hotwired/stimulus` to their stub with a synchronous hook given to `module.registerHooks()`,
  on the loading thread, instead of `module.register()`, which Node deprecates (DEP0205).
- Requires the latest minor of each dependency (`twig/twig` 3.31), and of each development requirement
  (`symfony/stimulus-bundle` 3.8).

## 0.1.0-alpha - 2026-11-13

### Added

- `PhilPwaBundle` and its configuration `phil_pwa`: the manifest, the service worker, the layout of the offline page
  and the cache of the manifest.
- The manifest: `Manifest`, `Icon`, `Shortcut`, `DisplayMode`, `Orientation` and `IconPurpose`, every member checked,
  paths resolved as a browser does, read by `ManifestReader`, with the fuzz target `manifest`, and written by
  `ManifestDocument` at `/manifest.webmanifest`, icons at the addresses `AssetUrls` gives.
- The service worker: `WorkerSettings`, `CacheRule` and `CacheStrategy`; `ServiceWorkerScript`, which serves at
  `/sw.js` the settings, their version and `importScripts()` of the worker served by AssetMapper; the worker of the
  bundle, with its versioned precache list, network-first navigations, cache-first and network-first rules, the
  offline page and skip waiting; responses marked `private` or `no-store` never kept.
- `PrecacheProvider`, autoconfigured, for the paths of other bundles.
- The offline page at `/offline`, in English and French, and the Twig functions `phil_pwa_head()`,
  `phil_pwa_manifest_path()`, `phil_pwa_service_worker_path()` and `phil_pwa_scope()`.
- The Stimulus controller `phil--pwa-bundle--pwa`: registering, installing, updating, the connection and the full
  screen.
- The Stimulus controller `phil--pwa-bundle--presentation`: a page on a second screen through the Presentation API, or
  a window of its own and a BroadcastChannel.
- The Flex recipe, under `recipe/`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
