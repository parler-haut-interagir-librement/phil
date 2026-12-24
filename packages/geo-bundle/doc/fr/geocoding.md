<!-- phil-dev source-sha256=6eb3b806f45956bf2d33b6b4e123b7040e2740fb6fb8863f9fffca20fade23af -->
# Géocodage

```yaml
phil_geo:
    geocoding:
        providers: [nrcan, nominatim, google_maps]   # asked in this order
        nominatim:
            user_agent: 'Example (contact@example.com)'
            base_url: 'https://nominatim.openstreetmap.org'
            limit: 5
        google_maps:
            api_key: '%env(GOOGLE_MAPS_KEY)%'
        nrcan:
            limit: 5
        photon:
            base_url: 'https://photon.komoot.io'
            languages: [de, en, fr]
        opencage:
            api_key: '%env(OPENCAGE_KEY)%'
        here:
            api_key: '%env(HERE_KEY)%'
        mapbox:
            access_token: '%env(MAPBOX_TOKEN)%'
            permanent: false        # true: answers that may be kept, billed
        azure_maps:
            subscription_key: '%env(AZURE_MAPS_KEY)%'
        adresses_quebec:
            limit: 5
        cache:
            pool: cache.app
            lifetime: 604800
    http:
        client: http_client
        timeout: 3.0
        max_duration: 5.0
    ip_locator:
        maxmind:
            database: '%kernel.project_dir%/var/geoip/GeoLite2-City.mmdb'
            locale: fr
            account_id: '%env(MAXMIND_ACCOUNT_ID)%'
            license_key: '%env(MAXMIND_LICENSE_KEY)%'
        ipstack:
            access_key: '%env(IPSTACK_KEY)%'
```

| Option | Valeur par défaut | Rôle |
|---|---|---|
| `http.client` | `http_client` | L'identifiant du service du client HTTP des géocodeurs, d'ipstack et du programme de mise à jour de MaxMind |
| `http.timeout` | `3.0` | L'attente la plus longue d'un octet de réponse, en secondes, au-dessus de zéro et d'au plus 120 |
| `http.max_duration` | `5.0` | L'appel le plus long d'un géocodeur ou d'ipstack, en secondes, au moins égal à `http.timeout` ; le téléchargement de la base MaxMind attend 30 secondes au plus un octet et n'a aucune autre borne |
| `geocoding.providers` | aucune | `nominatim`, `google_maps`, `nrcan`, `photon`, `opencage`, `here`, `mapbox`, `azure_maps`, `adresses_quebec` ; sans fournisseur, aucun `Geocoder` n'est enregistré |
| `geocoding.nominatim.user_agent` | | Requis avec Nominatim : le site et la façon de le joindre |
| `geocoding.nominatim.base_url` | le serveur public | Un autre serveur, le vôtre |
| `geocoding.nominatim.limit` | `5` | Le nombre maximal de lieux que donne une adresse, de 1 à 40 |
| `geocoding.google_maps.api_key` | | Requis avec Google Maps |
| `geocoding.google_maps.base_url` | la Geocoding API | |
| `geocoding.nrcan.base_url` | le service de Ressources naturelles Canada | |
| `geocoding.nrcan.limit` | `5` | Le nombre maximal de lieux que donne une adresse, de 1 à 40 |
| `geocoding.photon.base_url` | le serveur public | Votre propre serveur |
| `geocoding.photon.limit` | `5` | Le nombre maximal de lieux que donne une adresse, de 1 à 40 |
| `geocoding.photon.languages` | `[de, en, fr]` | Les langues que connaît le serveur ; une locale dans une autre langue n'est pas envoyée |
| `geocoding.opencage.api_key` | | Requis avec OpenCage |
| `geocoding.opencage.base_url`, `limit` | son API, `5` | Le nombre maximal de lieux que donne une adresse, de 1 à 100 |
| `geocoding.here.api_key` | | Requis avec HERE |
| `geocoding.here.geocode_url`, `reverse_url`, `limit` | son API, `5` | Le nombre maximal de lieux, de 1 à 100 |
| `geocoding.mapbox.access_token` | | Requis avec Mapbox |
| `geocoding.mapbox.base_url`, `limit` | l'API v6, `5` | Le nombre maximal de lieux que donne une adresse, de 1 à 10 |
| `geocoding.mapbox.permanent` | `false` | Des réponses qui peuvent être conservées, que Mapbox facture ; les réponses temporaires ne peuvent pas être mises en cache |
| `geocoding.azure_maps.subscription_key` | | Requis avec Azure Maps |
| `geocoding.azure_maps.base_url`, `limit`, `api_version` | son API, `5`, `2026-01-01` | Le nombre maximal de lieux que donne une adresse, de 1 à 20 |
| `geocoding.adresses_quebec.base_url`, `limit` | le service du Gouvernement du Québec, `5` | Le nombre maximal de lieux que donne une adresse, de 1 à 40 |
| `geocoding.cache.pool` | aucune | Un pool de cache qui conserve les réponses |
| `geocoding.cache.lifetime` | `604800` | Les secondes pendant lesquelles une réponse est conservée, une semaine |
| `ip_locator.maxmind.database` | aucune | Le chemin d'une base de villes MaxMind : l'enregistre comme `IpLocator`, avant ipstack |
| `ip_locator.maxmind.locale` | `en` | La langue des noms, l'anglais quand la base n'en a aucun dans cette langue |
| `ip_locator.maxmind.account_id`, `license_key` | aucune | Le compte MaxMind avec lequel `phil:geo:maxmind:update` télécharge : les deux ou aucun, et seulement avec une `database` ; ensemble, ils enregistrent la commande |
| `ip_locator.maxmind.edition` | `GeoLite2-City` | L'édition téléchargée : `GeoIP2-City` sur un compte payant |
| `ip_locator.maxmind.download_url` | celle de MaxMind | |
| `ip_locator.maxmind.lock.factory` | aucune | L'identifiant du service de la fabrique de Symfony Lock sous laquelle s'exécute `phil:geo:maxmind:update`, comme `lock.factory` ; sans elle, un fichier flock à côté de la base |
| `ip_locator.maxmind.lock.ttl` | `3600` | Les secondes que vit au plus le verrou dans un stockage dont les verrous expirent, au moins 1 : plus que le téléchargement le plus lent. Le fichier flock n'en tient pas compte |
| `ip_locator.ipstack.access_key` | aucune | Enregistre le localisateur ipstack |
| `ip_locator.ipstack.base_url` | `https://api.ipstack.com` | `http://api.ipstack.com` pour un forfait qui ne répond qu'en HTTP simple, ce qui envoie en clair l'adresse IP du visiteur et la clé d'accès |

Un seul fournisseur est le `Geocoder` ; plusieurs forment un `ChainGeocoder`, interrogés dans leur ordre ; avec un pool,
l'ensemble est un `CachedGeocoder`. Chaque adaptateur prend le client `http.client`, le service `http_client` de FrameworkBundle par
défaut, avec les délais de `http`. Un pool
conserve les réponses de chaque fournisseur : la configuration refuse donc un pool quand les fournisseurs comprennent
Mapbox sans `permanent`, puisque ses conditions interdisent de conserver ses réponses temporaires. Gardez une durée de
vie sous trente jours avec HERE ([les conditions de chacun](../../../geo/doc/fr/geocoding.md)).

| Id | |
|---|---|
| `phil_geo.geocoder.{provider}` : `nominatim`, `google_maps`, `nrcan`, `photon`, `opencage`, `here`, `mapbox`, `azure_maps`, `adresses_quebec` | chaque fournisseur listé |
| `phil_geo.geocoder.chain` | avec plusieurs fournisseurs |
| `phil_geo.geocoder.cached` | avec un pool |
| `Phil\Geo\Geocoding\Geocoder` | alias du dernier d'entre eux |
| `phil_geo.ip_locator.ipstack` | avec une clé d'accès ; alias `Phil\Geo\Geocoding\IpLocator` quand aucune base MaxMind n'est nommée |
| `phil_geo.maxmind.database`, alias `Phil\Geo\Geocoding\MaxMind\Database` | avec une base MaxMind |
| `phil_geo.ip_locator.maxmind`, alias `Phil\Geo\Geocoding\IpLocator` | avec une base MaxMind |
| `phil_geo.maxmind.updater`, `phil_geo.maxmind.update_command` | avec une base MaxMind, `account_id` et `license_key` |

La base MaxMind passe en premier : une adresse consultée sur le serveur ne le quitte jamais. Le fichier appartient à
l'application (tenu à jour par `phil:geo:maxmind:update` ou par `geoipupdate`), et le chemin n'a pas besoin d'exister à
la construction du conteneur : il est ouvert à la première recherche. Le lire ne demande aucun client HTTP : sans
`account_id` ni `license_key`, rien de ce qui télécharge n'est enregistré, et l'application peut se passer de
`symfony/http-client`. Le localisateur d'ipstack est enregistré avec sa clé d'accès même à côté d'une base, pour qui le
demande par son id.

```php
public function __construct(private Geocoder $geocoder) {}

$places = $this->geocoder->geocode($address, $request->getLocale());
```

Les lieux, les échecs et les fournisseurs sont ceux de `phil/geo` : voir son document sur le géocodage.

## Les miroirs d'un serveur auto-hébergé

Un serveur Nominatim ou Photon à soi tourne souvent sur plusieurs hôtes. Un client à portée du client HTTP de Symfony
les nomme : `base_uri` est le premier interrogé, et `retry_failed.base_uris` liste les autres, essayés à tour de rôle,
un par nouvelle tentative, quand une requête échoue. Le géocodeur prend ce client comme `http.client`, et un `base_url`
qui est un chemin :

```yaml
framework:
    http_client:
        scoped_clients:
            geocoding.client:
                base_uri: 'https://geo-a.example.org'
                retry_failed:
                    max_retries: 2
                    delay: 200
                    base_uris: ['https://geo-b.example.org', 'https://geo-c.example.org']

phil_geo:
    http:
        client: geocoding.client
    geocoding:
        providers: [nominatim]
        nominatim:
            user_agent: 'Example (contact@example.com)'
            base_url: '/nominatim'      # a path: the client puts the host in front of it
```

Le client résout le chemin par rapport à l'hôte de chaque tentative : `https://geo-a.example.org/nominatim/search`, puis
`https://geo-b.example.org/nominatim/search`. Un `base_url` qui est une adresse entière garde son hôte à chaque nouvelle
tentative : aucun miroir n'est donc interrogé. Chaque tentative a les délais d'attente de `http` : une recherche peut
retenir un *worker* pendant `max_retries + 1` fois `http.max_duration`, plus les délais entre les tentatives.

`http.client` sert chaque fournisseur, ipstack et la mise à jour de MaxMind. Un fournisseur public listé à côté de celui
qui est auto-hébergé passe par le même client avec une adresse à lui : ses échecs sont retentés aussi, sur son propre
hôte, et chaque nouvelle tentative est une requête que compte son quota.

## Le pays du visiteur

Avec un localisateur d'IP configuré, `Phil\GeoBundle\Infrastructure\Http\VisitorCountry` donne le code ISO 3166-1
alpha-2 du pays du visiteur, pour choisir une devise, une langue ou les règles qui s'appliquent ;
`geo_visitor_country()` le donne dans Twig.

```php
public function __construct(private VisitorCountry $country) {}

$code = $this->country->current();   // 'CA', or null
$code = $this->country->of($request);
```

- L'adresse est `Request::getClientIp()` : derrière un mandataire, réglez les mandataires de confiance de Symfony,
  sinon chaque visiteur a le pays du mandataire. Un en-tête qu'un client pourrait envoyer, comme `CF-IPCountry`, n'est
  jamais lu.
- L'adresse n'est gardée nulle part ; le code est gardé sur la requête, sous l'attribut `_phil_geo_visitor_country`,
  pour qu'une page ne demande qu'une fois au localisateur.
- La réponse est nulle pour une adresse inconnue, privée ou réservée, et quand le localisateur échoue : un pays est un
  indice, jamais une raison de refuser une page. Localiser l'adresse est un traitement de données personnelles :
  dites-le dans l'avis de confidentialité, et préférez la base MaxMind sur le serveur, qui n'envoie l'adresse nulle
  part, à ipstack.

## Tenir la base MaxMind à jour

```sh
bin/console phil:geo:maxmind:update           # downloads only when MaxMind has a newer database
bin/console phil:geo:maxmind:update --force   # downloads it anyway
```

La commande est enregistrée avec une base MaxMind, `account_id`, `license_key` et `symfony/console` ; elle interroge
MaxMind par le service `http_client`. Elle demande à MaxMind le SHA-256 de la plus récente archive de l'édition, avec le
compte et la clé de licence ; quand c'est la somme de contrôle conservée à côté de la base, dans
`GeoLite2-City.mmdb.sha256`, rien n'est téléchargé. Sinon, elle :

1. télécharge l'archive à côté de la base, sous un nom qui lui est propre, à mesure qu'elle arrive ;
2. la vérifie avec cette somme de contrôle ;
3. en extrait `GeoLite2-City.mmdb`, bloc par bloc, sans jamais garder toute l'archive en mémoire ;
4. l'ouvre, pour s'assurer que c'est une base MaxMind de l'édition demandée ;
5. écrit la somme de contrôle dans un fichier à elle, puis renomme la base par-dessus l'ancienne, en une seule étape, et
   la somme après elle. Arrêtée entre les deux, la prochaine mise à jour télécharge seulement l'archive une fois de plus.

Tout échec (un compte refusé, une archive qui ne correspond pas, un fichier qui n'est pas de l'édition demandée) laisse
la base en place et retire ses fichiers temporaires, et la commande échoue en donnant la raison. Une seule mise à jour
s'exécute à la fois : elle tient un verrou de Symfony Lock nommé d'après le chemin de la base, et une deuxième exécution
(un cron et une mise à jour forcée) échoue aussitôt sans toucher aux fichiers de la première. Sans `lock.factory`, le
verrou est un fichier flock à côté de la base, `sf.phil_geo.maxmind-` suivi d'un hachage ; des hôtes qui mettent à jour
une même base sur un stockage partagé, où flock peut ne pas tenir, nomment une fabrique dont ils partagent le magasin,
comme `lock.factory` sur Redis ou la base de données ; le verrou y expire après `lock.ttl` secondes, pour qu'un hôte qui
meurt en le tenant ne bloque pas les mises à jour pour de bon. La commande a besoin de `symfony/lock` : un compte
MaxMind sans lui est refusé. Exécutez-la chaque jour, puisque MaxMind publie GeoLite2 deux fois par semaine :

```text
0 4 * * * cd /var/www/site && bin/console phil:geo:maxmind:update --no-interaction
```

Une requête Web ouvre la base à sa première recherche : elle lit donc le nouveau fichier tout de suite. Un worker de
longue durée (un consommateur de Messenger, FrankenPHP en mode worker) garde le fichier qu'il a ouvert jusqu'à son
redémarrage.
