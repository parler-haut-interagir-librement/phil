<!-- phil-dev source-sha256=15e521a9e9c74e7696235edf19de2e0df6b7008c37c291b68c67ac83e8253d80 -->
# Twig

Les gabarits sont sous l'espace de noms `PhilContentExpiry`, et leurs textes dans le domaine `phil_content_expiry`. Ils
marchent sans JavaScript, et sont dessinés avec [les recettes du kit UX de
PHIL](installation.md#gabarits-et-traductions). Chaque `timezone` est facultatif et vaut UTC par défaut.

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

`states` vient de `Freshness::ofLanguages()`, `moments` de `Visibility::preview()`, `actions` de
`ExpiryActions::names()`, et `reviewers` donne un nom à chaque identifiant. Un chemin absent retire son formulaire.

| Formulaire | Envoie |
|---|---|
| Langues | `versions[<langue>]`, pour `Reviews::verifyLanguages()` |
| Embargo | `at` |
| Expiration | `at`, `action`, `target` |
| Responsable | `reviewer`, `days` ; vide pour aucun |

Chaque formulaire envoie son jeton dans `_token`, par `POST` : l'application le vérifie. `at` n'a pas de fuseau
horaire : l'application le lit dans celui qu'elle a donné au gabarit. Une `target` vide vaut `null`.

Le jeton vient en premier : PHP laisse tomber les derniers champs d'une requête qui en a plus que `max_input_vars`. Les
langues perdues restent à vérifier, et ne sont jamais attestées par erreur.

Chaque exception implémente `ContentExpiryException`, dont `translationKey()` nomme une phrase du domaine à montrer.

Une action de l'application est nommée par sa clé `action.<nom>` dans le même domaine.
