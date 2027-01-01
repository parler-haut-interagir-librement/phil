<!-- phil-dev source-sha256=e13dea1d89901e91a7a0111e0d0b758cdd0def04c24e2815d1dcd0a93771e282 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/rate-limit-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.2-alpha.

### Corrigé

- Un délai d'une seconde s'écrit « 1 seconde », et non « 1 secondes », dans les quatre messages et les deux langues.
  L'erreur d'un formulaire donne le nombre de secondes pour son pluriel.

## 0.4.1-alpha - 2026-12-29

### Corrigé

- La réponse à un refus, un problème en JSON ou la page, porte `Vary: Accept`, à côté du `Vary` de l'exception, pour
  qu'un cache garde les deux formes à part.

## 0.4.0-alpha - 2026-12-26

### Modifié

- **Rupture** : une requête refusée parce que le stockage de son limiteur est tombé reçoit la réponse `503 Service
  Unavailable` avec `Retry-After: 60`, et non plus 429 : le client n'a rien fait de mal. `RateLimitEnforcer` lève
  alors `RateLimitUnavailable`, une `ServiceUnavailableHttpException`, au lieu de `TooManyRequests` : du code qui
  attrape celle-ci pour traiter une panne attrape les deux. Un formulaire reçoit sa propre erreur, « Ce formulaire ne
  peut pas être reçu pour le moment. »
- Un pool de cache qui tombe est un stockage qui tombe : les limiteurs comptent dans le `StrictCacheStorage` de
  `phil/rate-limit`, pour que `on_store_failure` s'applique quand le serveur d'un pool de `symfony/cache` est en panne,
  là où toutes les requêtes passaient. Les décomptes repartent de zéro une fois, à la mise à jour.
- Le bannissement progressif suit la même règle : un refus qui ne peut pas être compté contre sa clé garde son 429, et
  un bannissement qui ne peut pas être lu refuse la requête ou la laisse passer selon le `on_store_failure` du limiteur
  de pénalité, là où l'exception atteignait le visiteur. `BanList` lève une `RuntimeException` quand elle ne peut pas
  lire ou garder un bannissement.
- La page d'un refus reçoit aussi `status`, 429 ou 503.
- Demande `phil/rate-limit` 0.2.0-alpha.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- Un limiteur en observation laisse passer la requête quand son stockage tombe, comme il le fait pour tout refus.
- Une exception HTTP lancée par un limiteur — le 400 d'une `Idempotency-Key` mal formée, un 413 — était prise pour une
  panne de son stockage : un autre statut était répondu, et avec `on_store_failure: allow` la requête passait sans être
  comptée. Elle arrive maintenant au client telle quelle, sauf si le limiteur est en observation.
- Un pool de cache qui lève une exception sous les signalements d'abus ne change plus un refus en 500 : le refus garde son
  429, ou son bannissement, et le signalement est journalisé. Les adaptateurs de `symfony/cache` journalisent leurs
  pannes au lieu de les lever : ce sont d'autres pools qui étaient touchés.

## 0.3.3-alpha - 2026-12-22

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.3.2-alpha - 2026-12-18

### Sécurité

- Refuse `symfony/form` et `symfony/security-core` avant la 8.2.2 quand ils sont installés : le paquet s'en sert à
  l'exécution quand l'application les a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les
  versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/form` `CVE-2026-151734` et
  `CVE-2026-149616` ; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` et `CVE-2026-149627`.
- Exige `phil/rate-limit` 0.1.3-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.3.1-alpha - 2026-12-16

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel` et `symfony/routing` en 8.2.2 : les versions de sécurité de
  Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621`.

## 0.3.0-alpha - 2026-12-11

### Ajouté

- Le bannissement progressif, `ban` dans la configuration : chaque refus consomme sur un limiteur de pénalité pour la
  clé de la requête, et la clé qu'il refuse est bannie pour `duration`, ses requêtes répondues 429 avant le pare-feu
  avec les secondes restantes en `Retry-After`. Un bannissement distribue `KeyBanned` et journalise un avertissement ;
  un limiteur de pénalité en observation ne fait que journaliser. Les bannissements vivent dans un pool de cache, par
  le port `BanList`. Exige `psr/cache`.
- `RateLimitEnforcer::bounded()` : une clé comme la reçoit un limiteur, hachée au-delà de 200 octets.
- Le canal d'abus commun, `abuse` dans la configuration et actif par défaut : `AbuseReporter` distribue `AbuseDetected`
  pour chaque signalement et le journalise comme avertissement sur le canal `abuse`, une fois par type, client et route
  à chaque `window` (une minute), le client par son réseau avec `phil/ip-anonymizer` (/24 et /48), jamais son adresse.
  Un refus, un bannissement et chaque requête qu'un bannissement refuse s'y signalent ; les autres paquets le font par
  le service. Les signalements journalisés récemment vivent dans un pool de cache par le port `AbuseMemory`, le réseau
  vient du port `ClientAnonymizer`. phil/spam-protection-bundle, phil/standard-webhooks-bundle et
  phil/identity-provider-bundle s'y signalent aussi.
- `on_store_failure` sur chaque limiteur : ce qu'il fait quand son stockage tombe — Redis ou la base injoignable, un
  verrou impossible à prendre, toute `RuntimeException` du limiteur. `auto`, par défaut, refuse la soumission d'un
  formulaire et une requête d'une méthode non sûre (un paiement, une inscription) et laisse passer une lecture sans la
  compter ; `deny` refuse tout, `allow` laisse tout passer. Un refus répond 429 avec `Retry-After: 60` et sans en-tête de
  limite, un formulaire montre son erreur. Chaque panne distribue `RateLimitStoreFailed` et journalise une erreur qui
  nomme le limiteur, la route et le formulaire.
- La stratégie de clé `token` : `token:` et le HMAC-SHA-256 du jeton porteur de `Authorization`, sous le secret du
  bundle, sa casse gardée ; pas de clé sans jeton porteur.

### Modifié

- Les clés réseau, `network` dans la configuration, gardent /24 en IPv4 et /48 en IPv6 par défaut au lieu de /32 et
  /64 : les défauts de `phil/ip-anonymizer`, et les réseaux que nomme un signalement d'abus, si bien qu'une clé bannie
  est le réseau que voit l'exploitant.
- L'alias de la branche `main` est `0.3.x-dev`, la version mineure qu'ouvrent ces changements, pour que les paquets
  qui exigent la 0.3 s'installent à côté de la branche principale.

## 0.2.1-alpha - 2026-12-01

### Modifié

- `RateLimitEnforcer::rateLimitOf()` sans horloge compte les moments de la décision à partir de l'horloge globale de
  `symfony/clock`, `Clock::get()`, que `ClockSensitiveTrait::mockTime()` fige dans un test. Exige `symfony/clock` 8.2.

## 0.2.0-alpha - 2026-11-29

Les contrôleurs portent le `#[RateLimit]` propre à Symfony, qui nomme les limiteurs du bundle.

### Mise à niveau

1. Remplacez `use Phil\RateLimitBundle\Domain\Attribute\RateLimit;` par
   `use Symfony\Component\HttpKernel\Attribute\RateLimit;` sur les contrôleurs, et renommez `tokens:` l'argument
   `amount:` de chaque attribut. L'argument `key:` continue de nommer une stratégie de clé : `ip`, `user`,
   `user_or_ip`, `ip_route` ou l'identifiant d'un service `KeyResolver`.
2. Gardez activé le `rate_limiter` du framework, comme il l'est par défaut : son écouteur applique l'attribut.
3. Renommez un limiteur de `phil_rate_limit.limiters` qui partage son nom avec un limiteur de la configuration
   `rate_limiter` du framework : la construction refuse deux limiteurs d'un même nom.
4. Dans le code, remplacez `new RateLimit(...)` donné à `RateLimitEnforcer::enforce()` ou à l'option `rate_limit` d'un
   formulaire par `new Phil\RateLimitBundle\Domain\ValueObject\Rule(...)`, dont les arguments sont les mêmes.
5. Un écouteur de chaque refus peut écouter le `RateLimitExceededEvent` de Symfony, que le bundle distribue maintenant
   aussi ; un écouteur des deux événements entend deux fois chaque refus du bundle.

### Ajouté

- `Infrastructure\RateLimiter\AttributeLimiterFactory`, une pour chaque limiteur du bundle et des autres paquets,
  étiquetée `rate_limiter` avec son nom, pour que le `#[RateLimit]` de Symfony la nomme ; `AttributeLimiter`, le
  limiteur d'une clé qu'elle crée, qui consomme et ne réserve ni ne réinitialise.
- `Infrastructure\RateLimiter\AttributeLimits` : la clé que calcule l'attribut de Symfony changée en clé du bundle —
  la clé par défaut de Symfony en la stratégie propre au limiteur, le nom d'une stratégie en cette stratégie, toute
  autre valeur en `key:` suivie de son HMAC-SHA-256 sous une clé dérivée du secret (`USAGE`
  `phil_rate_limit.attribute_key`) —, consommée par l'exécuteur, pour que l'attribut garde l'observation, les
  événements, les en-têtes et le répondeur du bundle, et remette la décision à son argument `RateLimit`.
- `RateLimitEnforcer::keyOf()`, `consume()`, `remember()` et `rateLimitOf()` : la clé d'une stratégie, une consommation
  pour une clé déjà hachée, la décision acceptée la plus serrée gardée sur la requête pour les en-têtes, et une décision
  sous la forme du `RateLimit` de `symfony/rate-limiter` ; `RateLimitEnforcer::DECISION_ATTRIBUTE` ; une horloge
  PSR-20 facultative.
- `KeyResolvers::has()`.
- La documentation de l'attribut de Symfony sur les limiteurs du bundle, et de l'ordre des limites à côté de la
  résolution des arguments et de `#[IsGranted]`.
- Le banc d'essai d'une consommation de l'attribut de Symfony.

### Modifié

- `Domain\Attribute\RateLimit` devient `Domain\ValueObject\Rule`, une simple valeur de la valeur par défaut de route et
  de l'option de formulaire, et non plus un attribut ; `RateLimitRules` la lit.
- Un refus distribue aussi le `RateLimitExceededEvent` de Symfony, après `RateLimitExceeded`, avec la clé hachée.
- La valeur par défaut de route est comptée avant les attributs, sur `kernel.controller` avant l'écouteur d'attributs
  de Symfony, et son attribut de requête `_rate_limit`, le nom sous lequel l'écouteur de Symfony garde ce qu'il a
  consommé, est retiré une fois lu, à chaque requête.
- La réponse porte les en-têtes du limiteur le plus serré de la valeur par défaut de route et des attributs ; un `429`
  garde ceux du limiteur qui a refusé, et la réponse d'une sous-requête n'en reçoit aucun.
- `TooManyRequestsResponder` répond aussi à un refus de l'attribut de Symfony sur un limiteur de la configuration du
  framework, avec son `Retry-After`.
- `RateLimitCacheWarmer` vérifie le limiteur de chaque `#[RateLimit]` de Symfony parmi ceux étiquetés `rate_limiter`,
  et arrête la construction sur un contrôleur qui porte l'attribut quand le `rate_limiter` du framework est désactivé.
- `LimitersPass` fait échouer la construction sur un limiteur du bundle qui partage son nom avec un limiteur de la
  configuration du framework.

### Retiré

- `Domain\Attribute\RateLimit` : le `Symfony\Component\HttpKernel\Attribute\RateLimit` de Symfony prend sa place.

## 0.1.3-alpha - 2026-11-25

### Modifié

- Les dépendances de développement demandent la dernière version mineure de chaque dépendance (`twig/twig` 3.31,
  `symfony/polyfill-intl-normalizer` 1.43, `symfony/polyfill-mbstring` 1.43, `symfony/translation-contracts` 3.8).
- Les dépendances de développement exigent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.

### Sécurité

- Les clés des comptes étaient le HMAC de l'adresse ou de l'utilisateur sous le secret lui-même, `%kernel.secret%` par
  défaut, le même hachage que d'autres bundles gardaient pour la même adresse. `ClientIpKey`, `IpRouteKey` et `UserKey`
  dérivent leurs clés par HKDF-SHA256 sous `phil_rate_limit.client_ip_key`, `phil_rate_limit.ip_route_key` et
  `phil_rate_limit.user_key` (`USAGE` de chacune). Les comptes recommencent à la mise à jour.

## 0.1.2-alpha - 2026-11-20

Une personne, ou un client, compte une seule fois quelle que soit la forme de son identifiant ou de
son adresse.

### Ajouté

- `IdentifierKey::normalize()` : la forme d'un identifiant à partir de laquelle une clé est construite — décomposition
  de compatibilité, repli de casse, marques combinantes, caractères de format et de contrôle retirés, espaces rognées —,
  comme la limitation des connexions de Symfony construit la sienne. Elle passe par `symfony/string`, désormais exigé,
  et donne la même clé avec les extensions intl et mbstring ou avec les polyfills de `symfony/string`, pour chaque
  caractère qu'assigne Unicode 13.0 ; un test l'exécute sur les polyfills.
- Des tests de limiteurs qui comptent une même requête ensemble, sur les limiteurs de `symfony/rate-limiter` : un
  limiteur composé dont la partie la plus serrée refuse, et plusieurs règles sur une route, dans un ordre ou dans
  l'autre.

### Modifié

- Les extensions intl et mbstring sont suggérées, pour la vitesse ; `symfony/string` rejoint les dépendances.
- Les tests fonctionnels gardent leur conteneur compilé dans un répertoire propre à leur copie de travail et à leur
  environnement, et démarrent sur un cache vide les noyaux qui doivent échouer ; `symfony/filesystem` rejoint les
  dépendances de développement.

### Sécurité

- La stratégie `user` hachait l'identifiant tel que le donnait le fournisseur d'utilisateurs : `Ada` et `ada`, une
  lettre accentuée écrite composée ou décomposée, ou un identifiant avec une espace de largeur nulle comptaient à part.
  Il est d'abord normalisé par `IdentifierKey`.
- Une adresse IPv6 qui contient une adresse IPv4, `::ffff:203.0.113.7`, comptait à part de `203.0.113.7` : les
  stratégies `ip`, `user_or_ip` et `ip_route` lisent l'adresse IPv4 qu'elle contient.

## 0.1.1-alpha - 2026-11-14

### Sécurité

- `lock_factory` prend par défaut `auto` : chaque limiteur réserve sous `lock.factory` quand il est défini, comme le
  fait FrameworkBundle, pour que deux requêtes d'une même clé qui lisent le même état ne puissent plus franchir toutes
  les deux une limite pleine. `null` continue de réserver sans verrou ; une fabrique nommée qui n'est pas définie fait
  encore échouer la construction du conteneur.

### Modifié

- Documentation : les formulaires de connexion sont limités avec le `security.firewalls.<name>.login_throttling` de
  Symfony, qui compte chaque tentative avant que le mot de passe soit vérifié et regroupe les adresses IPv6 par /64 ;
  les exemples limitent plutôt une réinitialisation de mot de passe, et le bundle reste pour les API, les autres
  formulaires, les contrôleurs et les routes.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- `Domain\Attribute\RateLimit` : un attribut répétable des classes et actions de contrôleur qui nomme un limiteur, avec
  une quantité et une stratégie de clé facultatives, vérifié à sa construction.
- `Domain\ValueObject\Decision` : ce qu'a répondu un limiteur — accepté ou refusé, la limite, ce qui reste, les
  secondes jusqu'à la réinitialisation et jusqu'à ce qu'une requête refusée puisse passer, la fenêtre et le nom du
  limiteur —, et laquelle de deux décisions laisse le moins.
- `Domain\HeaderStyle` : les champs `RateLimit-Policy` et `RateLimit` de l'ébauche, les anciens `RateLimit-Limit`,
  `RateLimit-Remaining` et `RateLimit-Reset`, les deux ou aucun.
- `Domain\Exception\RateLimitException`, `InvalidRateLimit` et `UnknownLimiter`.
- `Application\Contract\Limiter`, `KeyResolver` et `AddressNormalizer` : les ports des limiteurs, des stratégies de
  clé et de la normalisation de l'adresse du client.
- `Application\Limiters` et `KeyResolvers` : les limiteurs avec leur clé et leur quantité par défaut et s'ils ne font
  qu'observer, et les stratégies de clé, par nom à partir de localisateurs de services.
- `Application\RateLimitRules` : la valeur par défaut de route `_rate_limit` et l'option de formulaire `rate_limit`
  lues comme des règles — un nom, une table de `limiter`, `amount` et `key`, ou une liste d'au plus seize.
- `Application\RateLimitEnforcer` : les règles d'une requête consommées dans l'ordre, une requête sans clé laissée non
  comptée, les soumissions d'un formulaire comptées à part, les clés de plus de 200 octets remplacées par leur SHA-256,
  le premier refus distribué et levé, la décision acceptée la plus serrée rendue ; le refus d'un limiteur en
  observation distribué comme `RateLimitObserved` et journalisé comme avertissement sur le canal `rate_limit`, sans la
  clé, et la requête laissée passer.
- `Application\RateLimitHeaders` : les en-têtes de limite de débit d'une décision dans le style configuré, aucun sans
  limite.
- `Application\Event\RateLimitExceeded` : le limiteur, la clé hachée, la décision, la route et le formulaire d'un refus.
- `Application\Event\RateLimitObserved` : les mêmes champs, pour un refus qu'un limiteur en observation n'a pas
  appliqué.
- `Application\Exception\TooManyRequests` : `429 Too Many Requests` avec `Retry-After` et les en-têtes de limite de
  débit.
- `Infrastructure\Http\RateLimitListener` : les attributs de la classe, puis de l'action, puis la valeur par défaut de
  route appliqués avant que le contrôleur s'exécute, sur les requêtes principales seulement, et les en-têtes du
  limiteur le plus serré sur la réponse.
- `Infrastructure\Http\TooManyRequestsResponder` : un problème RFC 9457 en `application/problem+json` à une requête
  dont le format ou le premier type acceptable est JSON, la page Twig `@PhilRateLimit/too_many_requests.html.twig` aux
  autres, la page d'erreur de Symfony sans Twig ; les mots traduits dans le domaine `phil_rate_limit`.
- `Infrastructure\Key\ClientIpKey`, `UserKey`, `UserOrIpKey` et `IpRouteKey` : les stratégies `ip`, `user`,
  `user_or_ip` et `ip_route`, chacune un HMAC-SHA-256 sous le secret du bundle ; une adresse IPv6 compte par son /64 à
  moins qu'un normaliseur soit donné.
- `Infrastructure\IpAnonymizer\NetworkAddress` : le réseau du client plutôt que son hôte, avec la troncature de
  phil/ip-anonymizer.
- `Infrastructure\RateLimiter\SymfonyLimiter` : une fabrique de symfony/rate-limiter comme limiteur, l'attente
  arrondie à la seconde supérieure, la réinitialisation venant du limiteur ou de la fenêtre, aucun en-tête pour
  `no_limit`.
- `Infrastructure\Form\RateLimitTypeExtension` : les soumissions d'un formulaire racine limitées par son option
  `rate_limit` ou par la section `forms`, un refus ajouté comme erreur de formulaire traduite.
- `PhilRateLimitBundle` et la configuration `phil_rate_limit` : le secret, le style des en-têtes, le gabarit d'erreur,
  le bassin de cache et la fabrique de verrous, `single_server`, les préfixes de réseau, les limiteurs — fenêtre fixe,
  fenêtre glissante, seau à jetons, composé, sans limite ou un service de fabrique, avec leur clé, leur quantité, leur
  bassin, leur stockage, leur verrou et `observe` — et les formulaires.
- `Infrastructure\DependencyInjection\RateLimitServices` : les services de la configuration, les options de chaque
  limiteur vérifiées en le construisant une fois.
- `Infrastructure\DependencyInjection\LimitersPass` : les limiteurs étiquetés `phil_rate_limit.limiter`, avec leurs
  `key`, `amount` et `observe`, et les stratégies
  étiquetées `phil_rate_limit.key_resolver` réunis ; la construction en échec sur un bassin de cache, un stockage ou
  une fabrique de verrous manquant, deux limiteurs d'un même nom, une stratégie de clé ou un limiteur de formulaire que
  rien ne déclare.
- La garde de `phil/rate-limit`, exigée : la construction en échec en `prod` sur un bassin ou un stockage local à
  chaque serveur, un `CacheStorage` suivi jusqu'à son bassin, à moins que `single_server` dise que l'application
  s'exécute sur un seul.
- `Infrastructure\Http\RateLimitCacheWarmer` : la valeur par défaut `_rate_limit` et les attributs `#[RateLimit]` de
  chaque route vérifiés à la construction du conteneur, un limiteur ou une stratégie de clé inconnus arrêtant la
  construction.
- Le gabarit `too_many_requests.html.twig` et les traductions anglaise et française.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- Le banc d'essai du surcoût de l'écouteur.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
