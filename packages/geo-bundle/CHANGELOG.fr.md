<!-- phil-dev source-sha256=60e5429d5ebe49b6f3372fbe94edf35cf27bae4462e5872bd2fa30b44b2f9c1c -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/geo-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.2-alpha.

### Modifié

- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- `DatabaseUpdater` écrit la nouvelle somme de contrôle dans un fichier à elle, la vérifie, puis la renomme par-dessus
  l'ancienne, une fois la base en place. Elle était écrite sur place sans vérification : un disque plein ou un arrêt à
  mi-chemin laissait une demi-somme. Une base ou une somme qui ne peut pas être remplacée est maintenant signalée, par
  `UpdateFailed`.

## 0.3.1-alpha - 2026-12-22

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.3.0-alpha - 2026-12-18

### Ajouté

- `Infrastructure\Http\VisitorCountry`, inscrit avec un localisateur d'IP : le code ISO 3166-1 alpha-2 du pays du
  visiteur, tiré de `Request::getClientIp()`, gardé sur la requête pour qu'une page ne demande qu'une fois au
  localisateur, nul quand l'adresse est inconnue ou que le localisateur échoue ; l'adresse n'est gardée nulle part.
  `geo_visitor_country()` le donne dans Twig.
- `geo_blur(meters)`, un filtre Twig : le milieu de la cellule du `CellGrid` de phil/geo où tombe la position.
- La valeur `radius` du contrôleur `distance-sort` : les lieux plus loin, et ceux sans position, sont cachés, dans le
  navigateur, pour que la position du visiteur n'atteigne jamais le serveur ; `sorted` porte alors `detail.shown`.
- La documentation du pays du visiteur, du floutage par cellule et du filtre par rayon, avec le `Radius` de phil/geo à
  côté de la requête Doctrine, en anglais et en français.

### Modifié

- `GeoExtension` prend le service `VisitorCountry` comme second argument, facultatif.
- Exige `phil/geo` 0.2, la version mineure qui sort avec lui, et aucune plus ancienne.

## 0.2.1-alpha - 2026-12-16

### Sécurité

- Exige `symfony/form` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/form` `CVE-2026-151734` et `CVE-2026-149616`.

## 0.2.0-alpha - 2026-12-11

### Ajouté

- `ip_locator.maxmind.lock.ttl` et `DatabaseUpdater::LOCK_TTL`, le dernier argument correspondant de
  `DatabaseUpdater` : les secondes que vit au plus le verrou de `phil:geo:maxmind:update` dans un stockage dont les
  verrous expirent, une heure par défaut, pour qu'un hôte qui meurt en le tenant ne bloque pas les mises à jour pour de
  bon. Le fichier flock par défaut n'en tient pas compte.

### Modifié

- Le verrou de `phil:geo:maxmind:update` se règle dans un seul nœud, `ip_locator.maxmind.lock`, comme dans
  phil/backup-bundle : `ip_locator.maxmind.lock_factory` devient `ip_locator.maxmind.lock.factory` ; renommez la clé
  dans votre configuration.
- L'alias de la branche `main` est `0.2.x-dev`, la version mineure qu'ouvrent ces changements, pour que les paquets
  qui exigent la 0.2 s'installent à côté de la branche principale.

- `symfony/lock` est suggéré, plus requis : seul un compte MaxMind, qui télécharge la base, en a besoin, et un tel
  compte sans le paquet est refusé avec le `composer require` à lancer. Une application qui règle
  `ip_locator.maxmind.account_id` exige elle-même `symfony/lock`.

- Le verrou d'une mise à jour est pris pour `lock.ttl` secondes au lieu d'aucune : avec un stockage dont les verrous
  expirent, comme Redis, la durée propre au stockage, 300 secondes pour Redis, n'écourte plus un téléchargement lent.
- L'archive que MaxMind envoie est comparée à sa somme publiée par `hash_equals()`, ce que l'analyse de propagation
  demande pour tout condensé : aucun secret n'est en jeu, et l'analyse n'a plus besoin d'une exception pour le fichier.

## 0.1.5-alpha - 2026-12-08

### Sécurité

- Exige `phil/geo` 0.1.2-alpha, dont les messages ne nomment plus l'adresse IP cherchée ; les versions antérieures ne
  sont plus acceptées.

### Ajouté

- `ip_locator.maxmind.lock_factory`, l'identifiant de service de la fabrique Symfony Lock sous laquelle s'exécute
  `phil:geo:maxmind:update`, et le dernier argument correspondant de `DatabaseUpdater` : les hôtes qui mettent à jour
  une même base sur un stockage partagé, où flock peut ne pas tenir, nomment une fabrique dont ils partagent le
  stockage.

### Modifié

- `DatabaseUpdater` prend son verrou par `symfony/lock`, désormais exigé, nommé `DatabaseUpdater::LOCK_PREFIX` suivi du
  SHA-256 du chemin de la base. Sans fabrique, le verrou est un fichier flock à côté de la base, `sf.phil_geo.maxmind-`
  suivi d'une empreinte, à la place de `<database>.lock`, qui peut être supprimé dès qu'aucune mise à jour de la version
  précédente ne s'exécute. Un verrou qui ne peut pas être pris fait échouer la mise à jour avec le motif.

## 0.1.4-alpha - 2026-12-02

### Modifié

- `symfony/translation` est exigé, et non plus suggéré : son `LocaleSwitcher`, dont `format_distance` suit la langue
  quand on ne lui en donne aucune, est toujours là pour rendre à la page sa langue après une sous-requête. La langue
  par défaut de PHP ne sert qu'à une application qui désactive le traducteur.

### Corrigé

- `format_distance` sans langue écrit les chiffres de la langue courante du `LocaleSwitcher` de Symfony, et de la
  langue par défaut de PHP seulement sans lui : une sous-requête dans une autre langue, qui laisse derrière elle la
  langue par défaut de PHP, ne change plus la langue du reste de la page. `symfony/translation-contracts` est exigé.

## 0.1.3-alpha - 2026-12-01

### Sécurité

- Exige `phil/geo` 0.1.1-alpha, qui met un délai d'expiration sur ses adaptateurs HTTP et n'envoie plus une adresse
  privée à ipstack ; les versions antérieures ne sont plus acceptées.

## 0.1.2-alpha - 2026-11-27

### Modifié

- Le mappage ORM de `Coordinates` est écrit en attributs Doctrine, sur
  `Infrastructure\Doctrine\CoordinatesEmbeddable`, au lieu de `config/doctrine/Coordinates.orm.xml`, qui est retiré :
  `Infrastructure\Doctrine\CoordinatesMappingDriver` les lit pour `Coordinates`, et une passe de compilation du bundle
  l'ajoute au gestionnaire d'entités par défaut quand l'ORM est configuré et que `doctrine_mapping` est activé
  (`PhilGeoBundle::DOCTRINE_MAPPING`). Les colonnes ne changent pas. Plus rien n'est ajouté au début de
  `doctrine.orm.mappings` ; une application qui déclarait le mappage `PhilGeo` sur un autre gestionnaire d'entités
  ajoute plutôt le pilote avec `DoctrineOrmMappingsPass`.

## 0.1.1-alpha - 2026-11-25

### Ajouté

- `phil_geo.http` : `client`, le client HTTP des géocodeurs, d'ipstack et du programme de mise à jour MaxMind
  (`http_client` par défaut), `timeout` (3 secondes) et `max_duration` (5 secondes), remis à chaque adaptateur comme
  ses `Timeouts` ; `DatabaseUpdater::TIMEOUT`, 30 secondes d'attente pour un octet du téléchargement.
  `GeocodingServices::register()` reçoit la configuration `http`, en dernier et facultative.

### Modifié

- Un test d'un répertoire non accessible en écriture est sauté quand les tests s'exécutent sous un utilisateur qui y
  écrit quand même, comme root dans un conteneur.
- Les tests Node résolvent `@hotwired/stimulus` vers leur bouchon avec un crochet synchrone donné à
  `module.registerHooks()`, sur le fil de chargement, au lieu de `module.register()`, que Node déclare obsolète
  (DEP0205).
- Les dépendances de développement demandent la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8,
  `doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31, …).
- Les dépendances de développement exigent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.

### Sécurité

- Les géocodeurs et ipstack s'exécutaient sur `http_client` sans délai d'expiration : un fournisseur lent retenait un
  *worker* jusqu'à `default_socket_timeout`, 60 secondes. Ils prennent les délais de `phil_geo.http`.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `Coordinates` comme objet intégrable Doctrine, `config/doctrine/Coordinates.orm.xml`.
- `PhilGeoBundle`, alias d'extension `phil_geo` (`doctrine_mapping`).
- Le géocodage : `phil_geo.geocoding` — `providers` (`nominatim`, `google_maps`, `opencage`, `here`, `mapbox`,
  `azure_maps`, `adresses_quebec`, `photon`, `nrcan`), leurs options et un `cache` — et `phil_geo.ip_locator.ipstack`,
  dont `base_url` vaut par défaut `https://api.ipstack.com` ; `GeocodingServices` enregistre les fournisseurs, la
  chaîne, le cache, `Geocoder` et `IpLocator` sur `http_client`. Les clés sont exigées pour `opencage`, `here`, `mapbox`
  et `azure_maps` ; `phil_geo.geocoding.photon` (`base_url`, `limit`, `languages`) n'a besoin d'aucune clé, pas plus que
  `phil_geo.geocoding.nrcan` (`base_url`, `limit`), Ressources naturelles Canada. La configuration refuse un
  `cache.pool` quand les fournisseurs comprennent `mapbox` sans `permanent`, dont les conditions interdisent de garder
  ses réponses temporaires.
- `phil_geo.ip_locator.maxmind` (`database`, `locale`) : une base de villes MaxMind sur le serveur comme
  `IpLocator`, avant ipstack ; `Database` câblée automatiquement.
- `CoordinatesType` et `CoordinatesTransformer`.
- `GeoExtension` : `geo_distance()`, `format_distance`, `geo_attributes()`, et la fonction Twig `geo_schema` : les
  données schema.org pour JSON-LD. `format_distance` construit un formateur de nombres par langue et garde ceux de
  64 langues au plus, et arrondit avant de choisir l'unité : 999,6 m donne `1 km`.
- Le contrôleur Stimulus `distance-sort` et son module `distance.js`, dans `assets/` ; `formatDistance()` arrondit
  avant de choisir l'unité et lit une langue Symfony comme `fr_CA` sous la forme `fr-CA`.
- `phil:geo:maxmind:update` et `DatabaseUpdater` : la dernière base MaxMind téléchargée avec le compte (`account_id`,
  `license_key`, `edition`, `download_url`), vérifiée contre son SHA-256, extraite de son archive et renommée
  par-dessus l'ancienne ; rien n'est téléchargé quand elle est déjà la plus récente. Les deux ne sont enregistrés
  qu'avec `account_id` et `license_key`, pour qu'une base seulement lue n'ait besoin d'aucun `http_client` ; le compte
  prend les deux réglages, et une `database`, sinon la configuration est refusée. `DatabaseUpdater` tient un verrou sur
  `<database>.lock` et écrit son archive et son fichier extrait sous des noms qui leur sont propres, pour que deux
  exécutions ne retirent ni ne lisent jamais les fichiers l'une de l'autre ; la seconde échoue sur-le-champ. Sa clé de
  licence est `#[SensitiveParameter]`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
