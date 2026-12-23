# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/ux-easyadmin-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.6-alpha.

### Changed

- `assets/styles/phil-ux-easyadmin.css`: rebuilt on the tokens of `phil/ux-css` 0.9, where what is disabled is less
  faint, its text at 3:1 or more.

## 0.1.5-alpha - 2026-12-22

### Changed

- `assets/styles/phil-ux-easyadmin.css`: rebuilt on the tokens of `phil/ux-css` 0.8, whose hues all have tones `15` and
  `99`. The look does not change.

## 0.1.4-alpha - 2026-12-16

### Security

- Requires `symfony/http-kernel` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the earlier
  versions, which are no longer accepted. The advisories fixed: `symfony/http-kernel` `CVE-2026-149617` (high),
  `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and
  `CVE-2026-151743`.

## 0.1.3-alpha - 2026-12-15

### Security

- Requires `easycorp/easyadmin-bundle` 5.11.2 or later: the security release of 2026-12-15 fixes the advisories on the
  versions up to 5.11.1, among them custom actions and nested forms that bypass `setEntityPermission()` or the
  `EA_ACCESS_ENTITY` voters, search, filters and sorting that read restricted fields, and uploaded files saved under an
  executable or HTML extension. The 22 advisories of 2026-12-15, all fixed in 5.11.2: `GHSA-6f79-wg5c-74vr` and
  `GHSA-cvr9-v475-4f6g` (high); `GHSA-3cr4-466w-9j8g`, `GHSA-3mpj-pg6f-9x92`, `GHSA-56hr-3hgv-4vhj`,
  `GHSA-5gf3-4xf8-c4gv`, `GHSA-7cqh-6xmc-mc82`, `GHSA-7jxc-c45j-363w`, `GHSA-8g6j-953x-4wh6`, `GHSA-8p36-cxcp-xg24`,
  `GHSA-f535-mffv-3hgr`, `GHSA-gv25-jrv5-cqj3`, `GHSA-hrrm-67rx-mcwv`, `GHSA-hv2m-4qpv-pj6g`, `GHSA-qgg8-6wx2-m7vw`,
  `GHSA-rh3m-7xvp-gfxc`, `GHSA-w7f5-c3qg-37r8`, `GHSA-wp2c-2c4w-fhmv` and `GHSA-xhhj-2rrf-xx5c` (moderate);
  `GHSA-2jh6-r7qp-8fg4`, `GHSA-3rf5-v82h-xgqv` and `GHSA-84qg-g3px-fp77` (low).

## 0.1.2-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-twig-component`), for its hardening of the requests the components answer;
  earlier versions are no longer accepted.
- Requires `easycorp/easyadmin-bundle` 5.11 or later, which escapes the formatted value of `ColorField` in its `title`
  attribute and bounds the page number of an index; the advisories fixed in 5.10.1 and 5.10.2 (GHSA-c5xv-2j99-45jj,
  GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) stay excluded.

## 0.1.1-alpha - 2026-11-25

### Changed

- The served stylesheet carries the tokens of `phil/ux-css` 0.6: `--phil-neutral-15`, and the dark surface on
  it.
- Requires the latest minor of each dependency (`phil/ux-css` 0.5), and of each development requirement
  (`doctrine/doctrine-bundle` 3.4, `symfony/ux-twig-component` 3.8, `twig/extra-bundle` 3.31).

### Security

- Requires `easycorp/easyadmin-bundle` 5.10.4 or later, the release that fixes eight advisories of the back office this
  theme dresses: GHSA-rrpv-c5fp-ppxr, GHSA-x7m7-8grf-r6m2, GHSA-v773-mfpm-hqgq, GHSA-4jgw-cjw7-8j52,
  GHSA-jqfc-9phg-ghr7, GHSA-f7rw-7wx5-3c54, GHSA-rjcw-39g5-9hqr and GHSA-63v8-jq78-cmg3.

## 0.1.0-alpha - 2026-11-13

### Added

- `PhilUxEasyAdminBundle`, extension alias `phil_ux_easy_admin`, and its key `theme`.
- The stylesheet `assets/styles/phil-ux-easyadmin.css`, mapped as `phil-ux-easyadmin/` with AssetMapper: the tokens of
  phil/ux-css under EasyAdmin's `vendor` layer, and the layer `phil-easyadmin`, declared after `ea`, giving
  EasyAdmin's variables — accent, surfaces, sidebar, text, links, borders, tables, forms, alerts, badges, corners,
  focus width and fonts — the PHIL UX roles, light and dark.
- `Infrastructure\EasyAdmin\ThemeStylesheet`, which links the stylesheet on every page of every dashboard, after the
  dashboard's own stylesheets and once.
- `Infrastructure\Stylesheet\ThemeSheet` and `bin/build.php`, which write the stylesheet from
  `assets/src/phil-ux-easyadmin.css` and the token files of phil/ux-css.
- The tests that hold the theme to EasyAdmin 5.10 and phil/ux-css 0.5: every variable it sets declared by EasyAdmin,
  every token it reads declared by phil/ux-css, and its colours computed by Chrome in both schemes.
- The Flex recipe `recipe/0.1/`, which registers the bundle and writes its configuration.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
