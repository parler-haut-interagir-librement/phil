<!-- phil-dev source-sha256=e510d8455353559696c5ace07ebba53fe838d3a83b1fbe3f3661654c0a02351c -->
# Fetch Metadata

Le navigateur dit au site d'où vient chaque requête, dans des en-têtes qu'aucune page ne peut écrire : `Sec-Fetch-Site`
(le site lui-même, un autre sous-domaine, un autre site, ou l'usager), `Sec-Fetch-Mode` (une navigation, un fetch, une
ressource) et `Sec-Fetch-Dest` (un document, une image, un script, un objet…). Le bundle les lit avant le pare-feu et
refuse par défaut ce qu'un autre site n'a aucune raison d'envoyer : un formulaire posté, un fetch, une image ou un
script chargé depuis ses pages. Un lien suivi depuis un autre site ouvre toujours la page.

```yaml
phil_browser_security:
    fetch_metadata:
        enabled: true
        mode: enforce          # enforce answers 403; observe logs and lets through
        same_site: true        # the other subdomains are trusted as the site itself
        exclude_paths:
            - /api             # an API that answers CORS requests from other sites
```

| Requête | `Sec-Fetch-Site` | Verdict |
|---|---|---|
| Envoyée par un client qui n'est pas un navigateur, ou par un navigateur trop ancien pour le dire | absent | passe |
| Du site lui-même, ou tapée, mise en favori | `same-origin`, `none` | passe |
| D'un autre sous-domaine | `same-site` | passe, sauf avec `same_site: false` |
| Un lien suivi, une page encadrée, par `GET` ou `HEAD` | `cross-site`, mode `navigate` | passe |
| Un formulaire posté, un fetch, une image, un script, un `<object>` ou un `<embed>` | `cross-site` | refusée |

La méthode jugée est celle que le navigateur a envoyée, jamais celle que nomme un paramètre `_method`. Une requête
refusée reçoit un `403 Forbidden` vide avant que le pare-feu ne la lise, pour qu'un formulaire posté depuis un autre site
n'atteigne jamais une connexion, une déconnexion ou un contrôleur. Chaque refus est journalisé comme avertissement avec
la route, la méthode et les trois en-têtes, jamais le chemin, qui peut porter un jeton.

## Imposée par défaut, observée d'abord

`enforce` est la valeur par défaut depuis la 0.3 : un site qui y passe, ou qui active la politique, peut d'abord régler
`mode: observe`, qui journalise chaque requête que la politique refuserait et la sert. Lisez les avertissements un
temps, mettez dans `exclude_paths` ou dans leur route les pages que d'autres sites atteignent à bon droit — un
fournisseur de paiement qui répond par POST, le `form_post` d'un fournisseur d'identité, le formulaire d'un partenaire,
une API avec CORS, des images que d'autres intègrent —, puis retirez `mode` pour imposer de nouveau. Les
[notes de mise à niveau](../../UPGRADE.fr.md) donnent les étapes depuis la 0.2.

## Une route

Le nom `fetch-metadata` agit avant que le contrôleur ne soit connu, donc seule une route peut le changer :

```yaml
oidc_callback:
    path: /login/oidc
    defaults:
        _browser_security:
            remove: [fetch-metadata]     # or replace: { fetch-metadata: observe } to watch it alone
```

## Ce que Symfony fait déjà

La protection CSRF de Symfony vérifie un jeton, ou l'`Origin` et le `Sec-Fetch-Site` d'un formulaire quand le jeton est
sans état ; elle couvre les formulaires qu'elle protège. La politique Fetch Metadata couvre chaque route d'un coup, les
lectures comprises : une image ou une réponse JSON qu'un autre site charge avec les témoins de l'usager.
