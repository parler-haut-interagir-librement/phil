# Twig

The templates are under the namespace `PhilContentExpiry`, and their texts in the `phil_content_expiry` domain. They
work without JavaScript, and are drawn with [the recipes of the PHIL UX
kit](installation.md#templates-and-translations). Every `timezone` is optional and defaults to UTC.

## The notice to readers

```twig
{{ include('@PhilContentExpiry/notice.html.twig', {state: state, timezone: 'America/Toronto'}, with_context: false) }}
```

`state` comes from `Freshness::of()`. Nothing is drawn for a content that is up to date.

## The panels of an editor

```twig
{{ include('@PhilContentExpiry/languages.html.twig', {
    states: states,
    names: {fr: 'Français', en: 'English'},
    path: path('app_content_verify', {content: reference}),
    csrf: csrf_token('content-verify'),
}, with_context: false) }}

{{ include('@PhilContentExpiry/dates.html.twig', {
    state: state,
    moments: moments,
    actions: actions,
    targets: {archives: 'Archives'},
    paths: {
        embargo: path('app_content_embargo', {content: reference, language: 'en'}),
        lift: path('app_content_lift', {content: reference, language: 'en'}),
        expire: path('app_content_expire', {content: reference, language: 'en'}),
        keep: path('app_content_keep', {content: reference, language: 'en'}),
    },
    csrf: csrf_token('content-dates'),
    timezone: 'America/Toronto',
}, with_context: false) }}

{{ include('@PhilContentExpiry/reviewer.html.twig', {
    state: state,
    reviewers: reviewers,
    path: path('app_content_reviewer', {content: reference, language: 'en'}),
    csrf: csrf_token('content-reviewer'),
}, with_context: false) }}
```

`states` comes from `Freshness::ofLanguages()`, `moments` from `Visibility::preview()`, `actions` from
`ExpiryActions::names()`, and `reviewers` gives a name to each identifier. A path left out leaves its form out.

| Form | Sends |
|---|---|
| Languages | `versions[<language>]`, for `Reviews::verifyLanguages()` |
| Embargo | `at` |
| Expiry | `at`, `action`, `target` |
| Reviewer | `reviewer`, `days`; empty for none |

Every form sends its token as `_token`, by `POST`: the application checks it. `at` has no time zone: the application
reads it in the one it gave to the template. An empty `target` is `null`.

The token comes first: PHP drops the last fields of a request that has more than `max_input_vars`, so the languages it
lost stay pending, and are never attested by mistake.

Every exception implements `ContentExpiryException`, whose `translationKey()` names a sentence of the domain to show.

An action of the application is named by its key `action.<name>` in the same domain.
