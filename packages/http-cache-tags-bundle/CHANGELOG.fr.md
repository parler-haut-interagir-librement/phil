<!-- phil-dev source-sha256=d939562b0805846c8d8617b58810762f55e7d729722405379c72105d207372fe -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/http-cache-tags-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.0-alpha.

### Ajouté

- `ResponseTags::lifetimes()`, `neverStore()` et les deux durées les plus courtes.
- `PurgeCursor`, où la purge planifiée garde sa dernière réussite, dans `cache.app` par défaut.

### Modifié

- La documentation dit qu'une purge douce peut encore montrer un moment un contenu retiré.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- `phil:http-cache-tags:purge-scheduled` reprend depuis sa dernière réussite : un retrait tombé pendant un arrêt est
  purgé, jusqu'à un jour en arrière. Elle avertit quand aucun service `ScheduledChanges` n'est trouvé.

### Sécurité

- Un fragment marqué `no-store`, ou `private` sans durée, ne laisse plus la page dans un cache partagé. La page devient
  `no-store, private`, ou `private`. Videz une fois le cache HTTP à la mise à niveau.
- Les durées d'un fragment sont lues à part pour les navigateurs et les caches partagés, fragment privé compris, moins
  son `Age`. Une page peut être gardée moins longtemps qu'avant.

## 0.2.1-alpha - 2026-12-22

### Corrigé

- La fenêtre de la purge planifiée dure le temps prévu autour d'un changement d'heure, quand l'horloge est dans un
  fuseau qui en a un : l'écart était d'une heure.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.2.0-alpha - 2026-12-18

### Sécurité

- La durée d'un fragment atteint la page : le `s-maxage` et le `max-age` de la réponse principale sont ramenés à la
  durée la plus courte que donnent ses fragments (`cache_max_age()`, `ResponseTags::maxAge()`, ou un fragment rendu en
  ligne avec son propre `Cache-Control`), pour qu'un bloc frais une minute ne reste plus dix minutes dans une page ; un
  fragment `private` qui a une durée rend la page `private`. Voir [Durée et variantes](doc/fr/variants.md).
- Le `Vary` des fragments atteint la page : `cache_vary()`, `ResponseTags::varyBy()` ou le `Vary` d'un fragment
  ajoutent `Accept-Language`, `Cookie` ou `Sec-GPC` à la réponse principale, une fois chacun, pour qu'un cache partagé
  ne serve plus la langue ou la réponse de consentement d'un visiteur à un autre. Le coût de chacun dans un cache
  partagé, et la façon de garder un bandeau de consentement hors de la page partagée, sont documentés.
- Une réponse qui pose ou efface le témoin de contexte, ou dont le rendu se fait dans une valeur de contexte que
  personne n'a déclarée, est rendue `private` : un cache partagé ne garde jamais le `Set-Cookie`, ni une variante que
  personne n'a bornée.
- Le témoin de contexte que renvoie un client est comparé à l'empreinte par `hash_equals()`, en temps constant, pour
  que la durée de la réponse ne dise rien du HMAC ; un témoin qui n'est pas une chaîne n'est pas l'empreinte.

### Ajouté

- `cache_changes_at()` et `ResponseTags::changesAt()` : une page expire quand son contenu est publié ou retiré par
  planification ; un moment déjà passé ne raccourcit rien.
- `ScheduledChanges`, configuré automatiquement avec l'étiquette `phil_http_cache_tags.schedule`, et
  `phil:http-cache-tags:purge-scheduled` : les entités publiées ou retirées dans la fenêtre, cinq minutes par défaut,
  sont passées aux résolveurs et leurs étiquettes purgées ; à lancer chaque minute. Elle demande `symfony/console` et une
  horloge PSR-20. Voir [Purge](doc/fr/purging.md#quand-une-publication-ou-un-retrait-était-planifié).
- `CacheContext`, configuré automatiquement avec l'étiquette `phil_http_cache_tags.context`, `ContextFingerprint` et
  `ContextCookieListener` : les valeurs des contextes (une devise, un affichage des taxes) sont réunies dans un HMAC
  sous une clé dérivée du secret du noyau, gardé dans le témoin `phil_cache_context` que le cache placé devant ajoute à
  sa clé, pour que les visiteurs d'un même contexte partagent une seule page ; `context.cookie` et
  `context.max_variants`, 32 par défaut, bornent les variantes.

### Modifié

- `symfony/http-foundation` est exigé : les écouteurs lisent et écrivent le `Cache-Control`, le `Vary` et les témoins
  de la réponse.

## 0.1.2-alpha - 2026-12-16

### Sécurité

- Exige `symfony/http-kernel` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les
  versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-kernel` `CVE-2026-149617` (élevé),
  `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et
  `CVE-2026-151743`.

## 0.1.1-alpha - 2026-11-25

### Ajouté

- `http.client`, `http.timeout` et `http.max_duration` : le client HTTP des purgeurs, `http_client` par défaut, et la
  durée que peut prendre un appel de purge, 5 et 10 secondes par défaut ; `TIMEOUT` et `MAX_DURATION` de `VarnishPurger`
  et de `CloudflarePurger`, et leurs deux derniers arguments, facultatifs.

### Modifié

- Les prérequis de développement demandent la dernière mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal`
  4.6, `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31, …).
- Les prérequis de développement prennent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.

### Sécurité

- `VarnishPurger` et `CloudflarePurger` appelés sans délai d'attente : un cache lent retenait un worker jusqu'à
  `default_socket_timeout`, 60 secondes. Chaque appel attend un octet 5 secondes au plus et dure 10 secondes au plus par
  défaut.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `CacheTag` (valeur), avec `tryOf()`, et `InvalidCacheTag`.
- `ResponseTags`, `Invalidator`, `CacheTagPurger` et `CacheTagResolver`.
- `VarnishPurger` et `CloudflarePurger`, qui purgent chaque cache et chaque morceau avant de lancer une seule
  `PurgeFailed` qui nomme chaque échec, erreurs de transport comprises.
- `PhilHttpCacheTagsBundle`, alias d'extension `phil_http_cache_tags`, clés `header`, `purger`, `varnish`, `cloudflare`
  et `invalidate_entities`.
- L'attribut `#[CacheTag]` ; `ResponseTagsListener`, qui laisse de côté une étiquette que la valeur de sa route empêche
  d'être une étiquette.
- `InvalidateOnFlushListener` ; `InvalidationFlushListener`, qui purge à la fin d'une requête, d'une commande ou du
  message d'un *worker* de Messenger, et journalise une purge refusée avec le `logger` du conteneur.
- `CacheTagExtension`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
