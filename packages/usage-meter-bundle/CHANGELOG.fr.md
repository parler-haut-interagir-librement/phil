<!-- phil-dev source-sha256=5c33f90fa900e9c2ab63397c9dd82a1cdd8927662c77fed07bc914ec6c5a346e -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/usage-meter-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.6-alpha.

### Sécurité

- Demande `phil/usage-meter` 0.2, et n'accepte plus les versions antérieures, où MySQL comptait sur un seul compteur
  deux comptes dont les identifiants diffèrent par la casse ou les accents. Exécutez sa migration sur MySQL et MariaDB.
- Refuse `phil/commerce-subscription-bundle` avant la 0.6 : sur MySQL et MariaDB, l'abonnement de `Ann` était trouvé
  pour `ann`. Exécutez sa migration sur MySQL et MariaDB.

## 0.1.5-alpha - 2026-12-26

### Modifié

- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.
- Exige `phil/usage-meter` 0.1.1-alpha ; les versions antérieures ne sont plus acceptées.

### Sécurité

- Un limiteur avec `idempotency_key` lisait en entier le corps d'une requête portant l'en-tête `Idempotency-Key` avant de
  regarder le quota, si long soit-il. Le corps est maintenant lu jusqu'à `idempotency_max_body`, un réglage de chaque
  limiteur, 10 Mio par défaut et 64 Mio au plus ; un corps plus long reçoit un 413 et n'est pas compté (audit P-63).
- Exige `phil/safe-http` 0.5.1-alpha, et `phil/rate-limit-bundle` 0.4 : avec une version antérieure, le 413 et le 400
  d'une clé mal formée étaient pris pour une panne du stockage, et `on_store_failure: allow` laissait passer la requête
  sans la compter.
- Refuse `phil/commerce-subscription-bundle` avant la 0.5.0-alpha quand il est installé : les versions antérieures
  passaient un cadeau de plusieurs périodes à un palier supérieur pour le prix d'une seule.

## 0.1.4-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/commerce-subscription-bundle` 0.4, la version mineure qui sort avec
  lui, et aucune plus ancienne.

### Sécurité

- Exige `phil/rate-limit-bundle` 0.3.3-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.3-alpha - 2026-12-16

### Modifié

- Les dépendances de développement acceptent `phil/commerce-subscription-bundle` 0.3, la version mineure de sa branche
  principale et aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Accepte `phil/rate-limit-bundle` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

### Sécurité

- Exige `symfony/http-foundation` et `symfony/http-kernel` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16
  corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743`.
- Exige `phil/rate-limit-bundle` 0.3.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.2-alpha - 2026-11-29

### Modifié

- Exige `phil/rate-limit-bundle` 0.2 : le `#[RateLimit]` de Symfony nomme les limiteurs qui comptent sur des
  compteurs, ses `tokens` à la place de `amount`, et la documentation suit.

## 0.1.1-alpha - 2026-11-25

### Modifié

- Les dépendances de développement demandent la dernière mineure de chaque dépendance (`doctrine/orm` 3.8,
  `doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4).

### Sécurité

- La clé sous laquelle une requête idempotente est gardée était le HMAC sous le secret lui-même, `%kernel.secret%` par
  défaut, avec lequel d'autres bundles calculaient leurs propres hachages. `MeterLimiter` dérive sa clé par
  HKDF-SHA256 sous `phil_usage_meter.meter_limiter` (`MeterLimiter::USAGE`) ; un secret vide garde une clé vide. Une
  requête répétée de part et d'autre de la mise à jour est comptée de nouveau.

## 0.1.0-alpha - 2026-11-20

### Ajouté

- `PhilUsageMeterBundle` et la configuration `phil_usage_meter` : le magasin, la connexion DBAL et les noms des
  tables, l'horloge, les fournisseurs de limites, les fonctionnalités d'abonnement et leur préfixe, le fournisseur
  d'ancres, les compteurs, les limiteurs de débit et le secret des hachages des clés d'idempotence.
- `ConfiguredMeters` : les compteurs de la configuration — une limite et exactement une période de calendrier dans un
  fuseau horaire, une fenêtre glissante en compartiments ou un cycle de facturation à partir d'une ancre — construits
  une fois au chargement pour qu'un mauvais compteur fasse échouer la construction du conteneur.
- `UsageMeterServices` : les services `Meters`, `UsageStore` et `UsageMeter` public ; le magasin DBAL avec
  `UsageSchemaListener` sur l'événement `postGenerateSchema` de la connexion, le magasin en mémoire, ou celui de
  l'application ; les fournisseurs de limites dans une `LimitChain`, avec `FeatureLimits::fromSubscriptions()` en
  dernier quand les fonctionnalités d'abonnement sont actives ; et une vérification que chaque limiteur de débit compte
  sur un compteur déclaré.
- `MeterLimiter` : un limiteur de `phil/rate-limit-bundle`, étiqueté `phil_rate_limit.limiter` avec son nom, sa
  stratégie de clé et sa quantité, un par entrée de `rate_limiters`, qui compte chaque requête sur son compteur pour la
  clé de la requête, pour que les limites du sujet et la période du compteur s'appliquent ; refusée avec la limite du
  compteur et les secondes avant que sa fenêtre ne libère de l'usage ; avec `idempotency_key`, une requête POST, PUT,
  PATCH ou DELETE comptée une fois par en-tête `Idempotency-Key`, la clé gardée sous forme d'un HMAC du limiteur, de la
  méthode, de l'URI, du corps et de la valeur, un en-tête mal formé recevant la réponse `400 Bad Request` ; la
  construction du conteneur échoue quand des limiteurs de débit sont déclarés sans `PhilRateLimitBundle`.
- `PurgeUsageCommand`, `phil:usage-meter:purge` : les compteurs et les clés qu'aucune fenêtre ne compte plus oubliés.
- La recette Flex dans `recipe/0.1` : le bundle enregistré et `config/packages/phil_usage_meter.yaml`, les compteurs
  sur la connexion DBAL `default`, sans compteur déclaré.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
