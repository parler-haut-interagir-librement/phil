# Pages

## The routes

| Route | Path | Page |
|---|---|---|
| `phil_legal_notices_legal_notice` | `/legal` | The legal notice in force |
| `phil_legal_notices_legal_notice_history` | `/legal/history` | Its versions |
| `phil_legal_notices_legal_notice_version` | `/legal/v{number}` | One version |
| `phil_legal_notices_privacy_policy` | `/privacy` | The privacy policy in force |
| `phil_legal_notices_privacy_policy_history` | `/privacy/history` | Its versions |
| `phil_legal_notices_privacy_policy_version` | `/privacy/v{number}` | One version |

`DocumentController::route(DocumentType $type, string $page = '')` gives these names. A document without a version in
force, a draft, a version that does not exist and a history without public versions are answered 404.

## What a page shows

The page of a version shows its title, its number and where it stands — in force since a date, taking effect on a
date, replaced, withdrawn —, a link to the history, the summary of its changes, a link to the next version announced,
then its body. The privacy policy also lists the retention periods, as a table, and the consent categories with their
cookies, unless `pages.retention_section` or `pages.consent_section` is off — for a body that places them itself with
`${retention.<id>}` and `${consent.<key>}`. These sections are those of today: a policy replaced or withdrawn does not
show them, and links to the version in force instead.

An old version shows the values of today in its text too, unless it keeps its own: see
[What a version keeps](configuration.md#what-a-version-keeps).

The history lists the published and withdrawn versions, the newest first, with their effective dates and summaries,
the version in force marked as the current one of the list, `aria-current="true"`.

The body is shown in the locale of the request, else in its language, else in `default_locale`; every text of the
pages, its punctuation included, is in the `phil_legal_notices` domain, in English and French, and a template writes no
word of its own: a site changes a text, or adds a language, with a translation file of that domain. Each response
carries a `Content-Language`; the page in force and the history are cached for five minutes, a version for an hour, and
each until the next version takes effect at most. A version added or withdrawn by a deployment empties no cache: the
pages say so once their time is over.

### A text in another language

A body, a summary, a cookie category or its description that is not written in the language of the page is shown in the
one it has, with its `lang` and `dir="auto"`, so that a screen reader says it with the right voice; the
`Content-Language` of a document then names both languages, `fr-CA, en`. A text in `fr` on a page in `fr_CA` is in the
language of the page. All of them fall back to `default_locale`, then to their first locale. Two texts have no `lang`:
the label of a retention period without one for the locale, whose language is not known, and the periods, which are
written in English in every language but French.

## The recipes of the kit

The templates draw their parts with recipes of the PHIL UX kit, installed in the application by the Symfony UX
Toolkit; nothing is rendered from `vendor/`:

```sh
php bin/console ux:install badge --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install table --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
```

| Template | Recipes |
|---|---|
| `document.html.twig` | `Badge` for where the version stands — `default` in force, `outline` taking effect, `secondary` replaced, `destructive` withdrawn —; `Table` with `Table:Header`, `Table:Body`, `Table:Row`, `Table:Head` and `Table:Cell` for the retention periods |
| `history.html.twig` | `Badge` for the version in force and the withdrawn ones |

The components are found under the components subdirectory of the `ux_toolkit`
configuration, as `phil_legal_notices_kit('Table:Row')` names them; in an environment where the Toolkit is not enabled,
as production often is, repeat it in the option `pages.kit_subdirectory`. A template of the application's own calls a
recipe the same way: `{% component (phil_legal_notices_kit('Badge')) with {variant: 'secondary'} %}`.

The cookies of a consent category are written as a list in the language of the page — `_pk_id.*, _pk_ses.*, and
_pk_ref.*`, `_pk_id.*, _pk_ses.* et _pk_ref.*` — by the `format_list` filter of twig/intl-extra. The footer links start
with a capital by the `u.title` filter of twig/string-extra, which leaves the other letters as the label writes them:
`WCAG statement`, where `capitalize` would write `Wcag statement`. The bundle registers both extensions, and
`TwigExtraExtensionPass` removes each one when the application registers its own: TwigExtraBundle with its intl or
string part enabled, or a Twig extension of the class `Twig\Extra\Intl\IntlExtension` or
`Twig\Extra\String\StringExtension`. Twig always holds one of each.

## Templates

| Template | Context |
|---|---|
| `@PhilLegalNotices/document.html.twig` | `type`, `version`, `html` and its `html_lang`, `summary` and its `summary_lang`, `retention`, `consent` with the `label_lang` and `description_lang` of each row, `sections_current`, `now`, `in_force`, `upcoming`, `layout` |
| `@PhilLegalNotices/history.html.twig` | `type`, `versions`, `summaries` by number — `null`, or a `text` and its `lang` —, `now`, `in_force`, `upcoming`, `layout` |
| `@PhilLegalNotices/_links.html.twig` | none: it calls `phil_legal_notices_links()` |
| `@PhilLegalNotices/layout.html.twig` | the blocks `title` and `content`, and the footer links |

Each `…lang` is a language tag when the text is in another language than the page, `null` otherwise.
`sections_current` is true when the page sends to the version in force for the sections of today. An application that
overrides `document.html.twig` or `history.html.twig` takes up these variables.

The layout of the bundle is a bare HTML page; the application's layout loads the stylesheet of phil/ux-css, which gives
the recipes their look and dresses the rest of the page — headings, lists, links — without a class.

`pages.layout` names the layout the pages extend: the application's own, which defines `title` and `content`.

## Footer links

```twig
{{ include('@PhilLegalNotices/_links.html.twig') }}
```

`phil_legal_notices_links()` returns, for each document with a version in force, then for each policy of
`footer.terms_policies`, an `url`, a `label` translation key and its `domain`. The terms pages of phil/terms-bundle
link back to the documents when their layout includes the same template.
