<!-- phil-dev source-sha256=deae521f99f5463f2b99a30c4dd66de63345f23074bce714686a67ae09215ace -->
# Tests

```sh
vendor/bin/phpunit packages/safe-http/tests
```

| Domaine | Ce qui est couvert |
|---|---|
| `Limits`, `ReadRule` | Les valeurs par défaut, chaque borne et la valeur au-delà, des en-têtes sur deux lignes ou avec un caractère de contrôle |
| `AddressGuard` | Adresses normalisées ; adresses IP sous toutes leurs écritures, identifiants, port 0, autres schémas, étiquettes seules et longueurs refusés ; redirections absolues, relatives, sans schéma et avec `..` ; redirections vers d'autres schémas refusées ; redirections de HTTPS vers HTTP refusées, vers le même hôte et vers un autre, les adresses coupées et montrées sans informations d'utilisateur, requête ni fragment dans le message ; redirections de HTTP vers HTTPS et du même schéma suivies |
| `SafeHttpClient`, `SafeResponse` | Les limites dans chaque requête, le corps coupé à ses octets ou après sa marque — même coupée entre deux morceaux —, un morceau plus grand que les octets restants coupé avant de rejoindre le corps, le pic de mémoire proche des octets permis, les en-têtes bornés en octets et en nombre, comptés à mesure qu'ils arrivent et une fois tous arrivés, corps d'autres types non lus, statuts d'erreur comme réponses, `HEAD`, chaque sorte de redirection suivie et vérifiée, chaque sorte refusée de HTTPS vers HTTP avant que l'adresse HTTP soit demandée et suivie de HTTP vers HTTPS, une redirection relative depuis HTTPS gardée sur HTTPS, le compte des redirections, hôtes qui se résolvent vers la boucle locale, un réseau privé ou le point de terminaison de métadonnées refusés au départ et à une redirection, erreurs de transport, la durée totale à travers les redirections, `reset()`, le type de média et le jeu de caractères lus de la même façon sous une locale UTF-8 |
| `send()` | Méthodes en majuscules, `CONNECT`, `TRACE` et autres textes refusés avant toute requête ; noms d'en-têtes, noms faits de chiffres seulement, en-têtes réservés et valeurs refusés, les en-têtes bornés en octets et en nombre et le corps en octets, à la borne et au-delà ; adresses privées refusées ; chaque sorte de redirection refusée à une requête avec un corps ou d'une autre méthode ; redirections suivies par `GET`, `HEAD` et `OPTIONS` ; en-têtes conservés sur la même origine et retirés sur un autre hôte, schéma ou port ; une redirection de HTTPS vers HTTP refusée avant que les en-têtes soient renvoyés |
| `Retries` | Les méthodes et l'`Idempotency-Key` qui permettent une reprise, les statuts repris, le recul doublé jusqu'à son plus long délai, un `Retry-After` en secondes ou en date pour une `429` ou une `503` seulement, un illisible, les bornes |
| Reprises de `SafeHttpClient` | Repris jusqu'à une réponse, la dernière réponse ou erreur rendue une fois les reprises épuisées, aucune par défaut, les autres statuts et un `POST` non repris, un `POST` avec une `Idempotency-Key` repris, les attentes additionnées sur une `MockClock`, un `Retry-After` ou un recul au-delà de la durée totale non attendu, les adresses privées et les en-têtes au-delà des limites non repris, une reprise depuis l'adresse où menait une redirection |
| `RequestBody` | Un corps sous le plafond, vide, du plafond lui-même et d'un octet au-delà, le flux lu jusqu'à un octet au-delà du plafond et pas plus loin ; un `Content-Length` au-delà du plafond refusé avant qu'un octet soit lu — un de plus, plus long, plus grand avec autant de chiffres, avec des zéros de tête, plus long qu'un entier — ; une longueur dans le plafond, nulle, négative, vide, ou avec d'autres caractères avant ou après, qui laisse la lecture décider ; un corps plus long que sa longueur encore borné ; les bornes du plafond ; un corps déjà lu comme texte |
| `HtmlGuard` | Des pages dont l'arbre prendrait trop, par les éléments de mise en forme, l'imbrication, les attributs, des balises fermantes que l'analyseur ignore ou cachées dans un commentaire ; des pages ordinaires sans leurs balises fermantes facultatives, avec des scripts et des dessins ; des pages aux balises incertaines ; la borne exacte de chaque sorte de balise ; l'arbre d'une page acceptée dans son budget |

Les tests utilisent le `MockHttpClient` de Symfony et des adresses fixes : aucun test ne résout de nom ni n'ouvre de
connexion.

## Fuzzing

La cible `safe-http-addresses` donne à la garde des adresses et des redirections que personne n'a écrites, à partir des
germes de `tests/Fuzz/corpus/safe-http-addresses` : la première ligne comme adresse, la deuxième comme redirection à
partir d'une adresse connue. Chacune donne une adresse qui se relit comme elle-même, ou `RefusedAddress`, jamais une
autre exception.

La cible `safe-http-request-body` donne à `RequestBody::read()` des plafonds, des longueurs et des corps que personne
n'a écrits, à partir des germes de `tests/Fuzz/corpus/safe-http-request-body` : le premier mot de la première ligne
choisit le plafond, le reste de cette ligne est le `Content-Length`, et les autres lignes sont le corps. Chacun donne le
corps lui-même quand il tient et qu'aucune longueur n'annonce plus, ou `RequestBodyTooLarge` qui porte le plafond,
jamais une autre exception.

La cible `safe-http-retry-after` donne à `Retries::delay()` des valeurs de `Retry-After` que personne n'a écrites, à
partir des germes de `tests/Fuzz/corpus/safe-http-retry-after`, pour une `429`, une `503` et une `502`. Chacune donne
une attente finie à partir de 0 seconde, le recul de la `502` dans le plus long délai, jamais une exception. Elle a
trouvé qu'un octet NUL faisait lever une exception à l'analyseur de dates de PHP : la forme d'une date HTTP est
désormais vérifiée d'abord.

La cible `safe-http-html-guard` donne à `HtmlGuard` des pages que personne n'a écrites, à partir des graines de
`tests/Fuzz/corpus/safe-http-html-guard` : la première ligne commence la page, le reste est répété 200 fois. L'arbre
d'une page acceptée est bâti, et ne prend pas plus du double de la mémoire pour laquelle elle l'a été.

```sh
composer fuzz -- safe-http-addresses
composer fuzz -- safe-http-html-guard
composer fuzz -- safe-http-request-body
composer fuzz -- safe-http-retry-after
```
