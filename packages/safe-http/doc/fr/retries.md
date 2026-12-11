<!-- phil-dev source-sha256=71fb6c22bf26ac6645af0f130961199c8d113f84349e43aba8696a4cf9cb8a6d -->
# Reprises

Une lecture qui échoue parce que le tiers est occupé ou brièvement injoignable peut passer un instant plus tard. Avec
`Retries`, le client la renvoie de lui-même, dans des bornes :

```php
use Phil\SafeHttp\Retries;

$client = new SafeHttpClient(
    limits: new Limits(maxDuration: 10.0),
    retries: new Retries(max: 2, baseDelay: 0.2, maxDelay: 2.0),
);
```

| Champ | Défaut | Bornes | Rôle |
|---|---|---|---|
| `max` | 0 | 0 à 2 | Les essais après le premier ; aucun par défaut |
| `baseDelay` | 0.2 | 0,001 à 30 secondes | Le recul avant la première reprise |
| `maxDelay` | 2.0 | `baseDelay` à 30 secondes | Le plus long recul |

Des valeurs hors de leurs bornes lèvent `InvalidLimits`. Deux reprises au plus : davantage ne fait que s'empiler sur un
tiers qui peine déjà.

## Ce qui repart

- **La requête :** `GET`, `HEAD`, `PUT` ou `DELETE`, les méthodes idempotentes de la RFC 9110, ou une requête d'une
  autre méthode qui porte un en-tête `Idempotency-Key`, que le tiers lit pour répondre à une deuxième requête comme à
  la première. Un `POST` sans elle ne part jamais deux fois.
- **L'échec :** une erreur du transport (une connexion refusée ou coupée, le silence de l'hôte), ou une réponse
  `429 Too Many Requests`, `502 Bad Gateway`, `503 Service Unavailable` ou `504 Gateway Timeout`. Toute autre réponse
  est rendue telle quelle, une `500` comprise. Une adresse refusée, une chaîne de redirections trop longue et des
  en-têtes au-delà des limites ne repartent jamais.

Une reprise part de l'adresse qui a échoué : après une redirection, l'adresse où elle menait, toujours gardée.

## L'attente

Avant la reprise `n`, comptée à partir de 0, le client attend une part au hasard de `min(maxDelay, baseDelay × 2ⁿ)`, la
« gigue complète » du recul exponentiel : des clients qui ont échoué ensemble ne reviennent pas tous ensemble. Le
`Retry-After` d'une `429` ou d'une `503`, en secondes ou en date HTTP (la forme IMF-fixdate, espaces et tabulations
autour permis), remplace ce tirage ; celui d'une autre réponse, ou illisible, est ignoré.

Chaque attente compte dans `maxDuration`, la durée totale de la lecture : une attente qui finirait après elle arrête les
reprises, et la dernière réponse, ou la dernière erreur, est celle rendue. Un `Retry-After` d'une minute sur une
lecture de dix secondes n'est pas attendu.

Le client attend par son `clock`, une horloge de `symfony/clock` — `Clock::get()` par défaut —, qui date aussi un
`Retry-After` donné en date. Dans un test, une `MockClock` attend sans dormir et montre combien de temps le client a
attendu ; un `Randomizer` d'un moteur fixe, donné en `random`, rend le tirage connu.

## Derrière un disjoncteur

Une lecture reprise compte pour un seul appel dans son circuit seulement quand le disjoncteur garde l'appel à
`SafeHttpClient` : demandez au disjoncteur avant, et notez l'issue après. Un client de `phil/circuit-breaker-bundle`
donné à `SafeHttpClient` comme transport voit chaque essai comme un appel.
