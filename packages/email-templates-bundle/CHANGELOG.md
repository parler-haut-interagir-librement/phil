# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/email-templates-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.5.0-alpha.

### Added

- `locale_fallbacks`: the locales tried after the one asked for and its language, before the default locale, so that an
  email missing in `fr` goes out in `fr_CA` rather than in English. See
  [Which template is sent](doc/sites-and-versions.md#which-template-is-sent).
- `allow_localhost`, off by default: a `url` variable and the address of a button may name `localhost` or a name under
  `.localhost`, for development and tests. `VariableSchema::validate()` takes it, last and optional.

### Changed

- The development requirements accept `phil/tenancy-bundle` 0.5, the minor version its main branch opens, as well as
  0.4.
- The development requirements accept `phil/audit-bundle` 0.5, the minor version its main branch opens, as well as
  0.4.

### Fixed

- A page opened on a draft whose changes were abandoned since no longer saves over the next draft: abandoning the
  changes gives the draft a revision never used, where it took back that of the published version, in the content store
  as in the in-memory one. A `TemplateStore` of the application does the same.
- A save, and abandoning the changes, compare the revision the database holds once the root is locked, not the one read
  earlier in the request: two saves at once over the same revision no longer both pass on MySQL.
- An `Email` that already holds the images of a template rendered before is refused by `EmailComposer`, with
  `RenderingFailed`, instead of being sent with the images of both.
- A table cell marked `hidden` or `data-text="skip"` is left out of the plain-text part, as any other element: its text
  came out.
- The plain-text part keeps the blank lines of a `pre` block, and the indent of its first line at the start of an email:
  several blank lines became one.
- An email that `SendTemplatedEmail` asks for and the `DeliveryResolver` finds nothing for leaves a `notice` in the log,
  with its template and its reference: it was dropped without a word, even when the worker was only faster than the
  transaction.

### Security

- **Break.** In a Markdown body, a value is escaped as Markdown as well as HTML: a name given by a visitor could add a
  link or an image to an email. A template that wrote `<{{ url }}>`, or Markdown in a variable or an expression, writes
  it in its source instead: see [Markdown](doc/sandbox.md#markdown).
- **Break.** From a site, the templates every site shares ask `admin.shared_role`, in addition to `admin.role`: the
  administrator of one site could change the emails of all the others. Without it, nobody opens them there; name a role
  to keep them. An application of one site, without `site` nor tenant, changes nothing.
- A template can no longer exhaust the memory of the server with `format`, `split`, `replace`, `join`, `number_format`
  or a text doubled again and again: what a source computes is bounded while it renders, and no longer measured once it
  is done. See [the limits](doc/sandbox.md#the-limits).
- Requires `phil/content-bundle` 0.7.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.4.1-alpha - 2026-12-29

### Security

- Requires `phil/content-bundle` 0.6.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.4.0-alpha - 2026-12-26

### Added

- The identification of the sender of commercial emails, as Canada's anti-spam law asks: `commercial.templates` names
  them, `commercial.sender` says who sends them for an application of one site, `commercial.sites` for each of several,
  with a name, a mailing address and a contact. The default layout shows them; a site without its own sends nothing:
  `render()` throws `SenderNotIdentified`. `commercial.sender` with several sites is refused. See
  [Commercial emails](doc/rendering.md#commercial-emails).
- The layouts receive `sender`, null for an email that is not commercial.

### Changed

- Requires `phil/content-bundle` 0.5.2-alpha; earlier versions are no longer accepted.
- The Flex recipe of this version is `recipe/0.4`, with the sender of commercial emails commented; `recipe/0.1` stays as
  released.

### Security

- The placeholder of a component is recognised by a comparison of its nonce in constant time.
- Refuses `phil/audit-bundle` before 0.4.2-alpha, its latest security release, when installed; earlier versions are no
  longer accepted.
- Requires `phil/markup` 0.6.0-alpha, its latest security release; earlier versions are no longer accepted.
- Refuses `phil/tenancy-bundle` before 0.4.0-alpha, its latest security release, when installed; earlier versions are no
  longer accepted.

## 0.3.0-alpha - 2026-12-22

### Changed

- **Break.** The pages draw the `Select` recipe of `phil/ux-kit-bundle` where they drew `NativeSelect`, which the kit
  merged into it: install `select` in place of `native-select`. The control is the same `select`, under the `data-slot`
  `select`, its options under `select-option`.
- The development requirements take `phil/audit-bundle` 0.4 and `phil/tenancy-bundle` 0.3, the minor versions published
  on 2026-12-18, and no earlier ones.
- The administration follows the new `Button` and `Alert` of `phil/ux-kit-bundle`: the reset button and the refusals
  are in `danger`; the message of a change done is an alert rendered with the page, no longer wrapped in a
  `role="status"` region.
- A test holds the list of the templates to its number of queries, three per item at most. The development
  requirements take `phil/dev-tools`, whose `QueryBudget` counts them.

### Removed

- The Shadcn kit is no longer supported, nor tested: the administration is drawn by the recipes of
  `phil/ux-kit-bundle` alone. The development requirements drop `symfony/ux-toolkit` and `twig/html-extra`.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`. `CVE-2026-156288` touched the templates this package renders in a sandbox: the result of an
  operator, such as `[object] + []`, printed an object whose `__toString()` the policy does not allow.
- Requires `phil/content-bundle` 0.5.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.4-alpha - 2026-12-18

### Changed

- The development requirements take `phil/ux-kit-bundle`, the new name of `phil/ux-kit`, which the suggestions name too.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

### Security

- Refuses `symfony/http-foundation`, `symfony/http-kernel`, `symfony/mailer`, `symfony/routing` and
  `symfony/security-core` before 8.2.2 when installed: the package runs them when the application has them, and the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726`
  (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/mailer` `CVE-2026-149610` and
  `CVE-2026-151733`; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`;
  `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`.
- Requires `phil/markup` 0.5.0-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/content-bundle` 0.5.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.3-alpha - 2026-12-16

### Changed

- Requires `phil/markup` 0.4 and `phil/url` 0.2, the minor versions published on 2026-12-15, and no earlier ones.
- The development requirements take `phil/audit-bundle` 0.3, the minor version published on 2026-12-15, and no earlier
  one.

### Security

- Requires `symfony/mime` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the earlier
  versions, which are no longer accepted. The advisories fixed: `symfony/mime` `CVE-2026-149604` (high),
  `CVE-2026-149605` (high), `CVE-2026-149606` (high), `CVE-2026-149607` and `CVE-2026-149608`.
- Requires `phil/content-bundle` 0.4.4-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/email-address` 0.1.1-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/markup` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.2-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-toolkit`, `symfony/ux-twig-component`), for its hardening of the requests the
  components answer; earlier versions are no longer accepted.

## 0.2.1-alpha - 2026-12-08

### Security

- Requires `phil/markup` 0.3.2-alpha, which bounds the size of the tables it renders; earlier versions are no longer
  accepted.
- Requires `phil/content-bundle` 0.4.1-alpha, which no longer accepts the versions of `phil/markup` before its security
  fix; earlier versions are no longer accepted.

### Changed

- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.

## 0.2.0-alpha - 2026-12-01

### Added

- `SendTemplatedEmailHandler` handles a Mailer transport past the limit of its own `rate_limiter`: it throws a
  `RecoverableMessageHandlingException` whose delay is the limiter's, also when Mailer's own handler of
  `SendEmailMessage`, left unrouted, has wrapped it, for Messenger to send the email again once the limiter allows it.
  See [Sending from a message](doc/rendering.md#sending-from-a-message).

### Changed

- `InMemoryTemplateStore` given no clock dates a publication by the global clock of `symfony/clock`, `Clock::get()`, in
  UTC, which `ClockSensitiveTrait::mockTime()` freezes in a test. Requires `symfony/clock` 8.2.

### Security

- Requires `phil/content-bundle` 0.4, the minor version published on 2026-12-01: 0.3.0-alpha, which signed preview links
  under the secret itself and accepted a vulnerable `twig/twig` until 0.3.1-alpha, is no longer accepted.
- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-11-27

### Added

- `Domain\ValueObject\TemplateKey`, `Site` — a site or the shared scope —, `Locale` — `fr-CA` read as `fr_CA`, its
  language —, `TemplateDefinition` — subject, preheader, HTML or Markdown body, plain-text part, variable schema,
  segments, embedded images, every limit checked and every reason listed —, `TemplateDraft` — version, revision, state,
  version sent — and `TemplateVersion`, a published version; `BodyFormat`, `TemplateOrigin`, `PublicationState`; the
  exceptions `InvalidTemplate`, `InvalidVariables`, `UnknownTemplate`, `VersionConflict` and `RenderingFailed`, all
  `EmailTemplatesException`; the events `TemplateSaved`, `TemplatePublished`, `TemplateDraftDiscarded` and
  `TemplateReset`, identifiers only.
- `Domain\Schema\VariableSchema`, `Variable` and `VariableType`: named slots of nine types — text, integer, number,
  boolean, date, `http(s)` address read by `phil/url`, email address read by `phil/email-address`, list, object —,
  required or not, with defaults and sample values checked against their type, a description and limits; at most 100
  variables, nested 3 deep; values checked and normalized, each violation named by its path and never by its value.
- `Application\TemplateResolver`: locale by locale — the one asked for, its language, the default locale —, the version
  the site published, the shared one, then the default file, a draft never sent; the draft of a preview; a published
  version by number.
- `Infrastructure\Twig\SandboxedEngine`: every source in Twig's `Sandbox`, strict, in an environment of its own, with the
  allow-list of `SandboxRules` and the Intl filters when installed; strict variables; a body escaped as HTML, the
  subject, the preheader and the plain text as text; a Markdown body read by `phil/markup` and purified, its components
  kept whole; `check()` — syntax, policy, loops nested at most two deep, variables the schema does not declare —;
  an output ceiling; compiled templates cached by the hash of their source; `reset()` between requests. The filters and
  functions of the application's extensions tagged `phil_email_templates.sandbox_extension` once listed; with
  `twig/html-extra` 3.31.1 or later, whose `html_cva()` keeps to the sandbox's property allow-list.
- `Infrastructure\Twig\EmailComponents`: `button()`, `table()`, `image()`, `panel`, `footer` and `segment()`, drawn with
  tables and inline styles, writing text in the subject, the preheader and the plain-text part; addresses checked,
  every text escaped.
- `Application\Rendering\EmailRenderer`: render without sending, the values checked against the schema, the house
  layout, the inlined styles, the plain-text part written by `HtmlToText` unless the template writes its own, the
  embedded images; `RenderedEmail` with `isClippedByGmail()` and `htmlForBrowser()`; `RenderOptions`, `RenderContext`,
  `RenderedParts`, `EmbeddedImage` and `Theme`, the colours light and dark and the font, checked.
- `templates/email/layout.html.twig`, the house layout of the application's Twig: hidden preheader, brand, a column of
  600 pixels, `color-scheme` and a dark scheme through `prefers-color-scheme`; `TwigLayout`; `CssInlinerStyles` on
  `twig/cssinliner-extra`, `NoStyleInliner` without it; `DirectoryEmbedLoader` for PNG, JPEG and GIF images of one
  directory; `MarkupMarkdown`.
- `Application\EmailComposer`: a Symfony Mailer `Email` ready to send, its images attached inline, the configured sender
  when it has none. `Infrastructure\Messenger\SendTemplatedEmail`, identifiers only, and its handler through the
  application's `DeliveryResolver` and Mailer; `Application\Delivery`.
- `Application\EmailTemplates` and `TemplateValidator`: save the draft after the checks — compile, policy, declared
  variables, every variant rendered with the sample values —, a save over a stale revision refused; publish after the
  checks again; revert by copying a published version into the draft; discard the changes back to the published
  version; reset by taking the locale offline, draft and versions kept; current, draft, history of the published versions
  and the catalog of a site — origin of what is sent, version sent, state of the site's draft —; only keys a default file
  declares; the author an identifier or nobody; the events dispatched through PSR-14.
- `Infrastructure\Yaml\YamlDefaultTemplates`: one YAML file per key and locale, the application's directories before
  the bundle's; the defaults `confirmation`, `ticket` and `cancellation` in English and French.
- `Infrastructure\Content\ContentTemplateStore`, the default store: the templates as contents of
  `phil/content-bundle`, one root per template, scope and locale (`EmailTemplateContent`, its site, key and locale unique
  and in `utf8mb4_bin` on MySQL and MariaDB through `TemplateKeysCollation`) and its rows by stage and version
  (`EmailTemplateDimension`, `TemplateCapable` and `WorkflowCapable`, the template in its field values through
  `TemplatePayload`); writes through `ContentManager` and its workflow, a save locking the root; the mapping and the root
  prepended to `doctrine` and `phil_content` when DoctrineBundle and PhilContentBundle are enabled; the locales those of
  `phil_content.locales`. `InMemoryTemplateStore`, with the same rules, its publications dated by the clock.
- `Application\Contract\SiteScope`, `FixedSiteScope` and `TenancySiteScope`, the active tenant of `phil/tenancy-bundle`;
  `AuditTemplateChanges`, each change in the trail of `phil/audit-bundle`.
- `Application\Contract\PreviewRenderer`, `SamplePreviews` and `PreviewVariant`: every variant — no segment, each
  segment, all of them — with its sample values.
- `Infrastructure\Http\AdminController` and `config/routes_admin.php`: the list of the templates of a site or of the
  shared scope with the state of each draft, the page of a template — form of the draft, save, publish, revert, discard,
  take offline, published versions, preview of the draft —, the frame of a variant, as sent, as a draft or at a version,
  in an `<iframe sandbox>` served with a policy that runs no script; a configurable role, the stateless CSRF token
  `phil_email_templates_admin`; pages drawn by the recipes of the PHIL UX kit or of the Shadcn kit, in English and
  French; `KitComponents`, `AdminExtension`, `KitSubdirectoryPass`, `CsrfProtectionPass`.
- `phil:email-templates:list`, with the state of each draft, `phil:email-templates:check` and
  `phil:email-templates:render`, with `--draft` and `--template-version`.
- `PhilEmailTemplatesBundle` and its configuration `phil_email_templates`, `store: content` and `entity_manager`; the
  Flex recipe.
- The fuzz target `render` and its named seeds; the benchmark `RenderBench`.
- The documentation in `doc/`, one file per topic, indexed by the README, with the copy of templates kept in a table of
  versions into the contents; `CONTRIBUTING.md`, `SECURITY.md` and
  `CODE_OF_CONDUCT.md`.
