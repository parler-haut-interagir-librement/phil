<!-- phil-dev source-sha256=4a4916ab30938922c465672830c2312859d26a9781ccbad7af005b8504609336 -->
# Revue de production

[English](../production.md)

Les règles d'accès ne sont pas tout ce qu'un déploiement expose. `ProductionReview` juge l'application telle que la
production la fait tourner, et le vérificateur écrit ce qu'il trouve parmi les avertissements de configuration, après
ceux des détecteurs :

| Avertissement | Levé quand |
|---|---|
| `DEBUG` | Le noyau tourne en mode débogage (`APP_DEBUG`) : une page d'erreur montre la pile d'appels et la configuration. |
| `PROFILER` | Le profileur est activé : il garde chaque requête qu'il collecte, en-têtes, session et requêtes SQL compris. |
| `PROFILER_ROUTES` | Une route sous `/_profiler` ou `/_wdt` est chargée, même profileur éteint. |
| `API_DOCUMENTATION` | Une route sous l'un des `API_DOCUMENTATION_PATHS` est chargée : `/api/doc`, `/api/docs`, `/swagger`, `/openapi`, `/redoc`, `/graphiql`, `/api/graphql/graphiql`. |
| `TRUSTED_PROXIES` | `framework.trusted_proxies` contient une plage de toutes les adresses, comme `0.0.0.0/0` ou `::/0` : n'importe quel client forge son `X-Forwarded-For`. |
| `SOURCE_MAPS` | Le répertoire public sert des fichiers `.map` ; l'avertissement nomme les cinq premiers, triés, et compte les autres. |
| `SOURCE_MAP_SCAN_STOPPED` | La recherche a dépassé `MAX_SCANNED_ENTRIES` entrées (100 000) et s'est arrêtée. |
| `UNREADABLE_PUBLIC_DIRECTORY` | Le répertoire public ne peut pas être listé. |

La dernière règle d'`access_control` est le [refus par défaut](access-rules.md#le-refus-par-défaut) de
`SecurityConfigDetector`.

```php
use Phil\RouteAccessCheck\Production\ProductionReview;
use Phil\RouteAccessCheck\Production\ProductionSettings;

$review = new ProductionReview(new ProductionSettings(
    debug: false,
    profiler: false,
    trustedProxies: ['10.0.0.1'],
    publicDirectory: __DIR__.'/public',
));

$report = new RouteAccessChecker($detectors, reviews: [$review])->check($routes);
```

Un préfixe correspond à un chemin jusqu'à un `/`, un `.` ou un paramètre, sans égard à la casse : `/api/doc` désigne
`/api/doc.json` et `/api/doc/{area}`, pas `/api/document`. Le deuxième argument remplace la liste des chemins de
documentation. Une route de documentation est signalée même protégée : chargez-la en dev seulement, ou retirez son
chemin de la liste une fois protégée.

Les liens symboliques du répertoire public ne sont pas suivis. `REMOTE_ADDR` et les plages privées dans
`trusted_proxies` ne sont pas signalés : ils sont justes quand l'application n'est jointe que par son mandataire.

Lancez la revue dans l'environnement de production seulement : en dev, le mode débogage et le profileur sont attendus.
Le bundle le fait dans les environnements de `production.environments`.
