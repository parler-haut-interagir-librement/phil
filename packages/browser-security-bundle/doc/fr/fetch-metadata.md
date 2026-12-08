<!-- phil-dev source-sha256=1939c4f3fed7a2e1e6f47e12114bc93459ecb0079955dcad3cdf83609f2e5245 -->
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
        mode: observe          # observe logs and lets through; enforce answers 403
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

## Observer, puis imposer

`observe` est la valeur par défaut : chaque requête que la politique refuserait est journalisée et servie. Lisez les
avertissements un temps, mettez dans `exclude_paths` ou dans leur route les pages que d'autres sites atteignent à bon
droit — un fournisseur de paiement qui répond par POST, le `form_post` d'un fournisseur d'identité, le formulaire d'un
partenaire, une API avec CORS, des images que d'autres intègrent —, puis passez à `mode: enforce`.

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
