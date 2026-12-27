<!-- phil-dev source-sha256=626bca45b41203d6c7cc5ee0c60ee232faa9714648327fa3cce11da0d1a0e960 -->
# Twig

Les gabarits sont sous l'espace de noms `PhilContentExpiry`, et leurs textes dans le domaine `phil_content_expiry`. Ils marchent
sans JavaScript. Chaque `timezone` est facultatif et vaut UTC par défaut.

## L'avis aux lecteurs

```twig
{{ include('@PhilContentExpiry/notice.html.twig', {state: state, timezone: 'America/Toronto'}, with_context: false) }}
```

`state` vient de `Freshness::of()`. Rien n'est dessiné pour un contenu à jour.

## Les panneaux de l'éditeur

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

`states` vient de `Freshness::ofLanguages()`, `moments` de `Visibility::preview()`, `actions` de `ExpiryActions::names()`, et
`reviewers` donne un nom à chaque identifiant. Un chemin absent retire son formulaire.

| Formulaire | Envoie |
|---|---|
| Langues | `versions[<langue>]`, pour `Reviews::verifyLanguages()` |
| Embargo | `at` |
| Expiration | `at`, `action`, `target` |
| Responsable | `reviewer`, `days` ; vide pour aucun |

Chaque formulaire envoie son jeton dans `_token`, par `POST` : l'application le vérifie. `at` n'a pas de fuseau horaire :
l'application le lit dans celui qu'elle a donné au gabarit. Une `target` vide vaut `null`.

Chaque exception implémente `ContentExpiryException`, dont `translationKey()` nomme une phrase du domaine à montrer.

Une action de l'application est nommée par sa clé `action.<nom>` dans le même domaine.

`assets/expiry.css` contient le minimum dont les panneaux ont besoin : des cibles de 24 pixels, un tableau qui défile seul. Les
couleurs sont celles de l'application.
