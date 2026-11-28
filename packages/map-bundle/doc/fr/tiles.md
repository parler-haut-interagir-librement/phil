<!-- phil-dev source-sha256=a57fda77a2ac0fdf96dbf92e5a4af18e7553caacd0ed3660511de99362446699 -->
# Tuiles

Une carte géographique se dessine sur des tuiles, des images de 256 pixels que le navigateur va chercher pour chaque zoom
et chaque position. Celui qui les sert voit quelle partie du monde le visiteur regarde. `tiles.source` décide qui c'est.

| Source | Le navigateur demande à | Le serveur de tuiles voit |
|---|---|---|
| `proxy` (par défaut) | le site | le site, sous son agent utilisateur ; jamais l'adresse, les témoins ni le référent du visiteur |
| `direct` | le serveur de tuiles | l'adresse du visiteur ; pas de référent, et pas de témoins lorsque `anonymous` est activé |
| `pmtiles` | le site, pour des plages d'octets d'une seule archive | personne : il n'y a pas de serveur de tuiles |
| `none` | rien | personne : les marqueurs et les formes seulement |

## Le mandataire

`ProxiedTiles` dirige Leaflet vers la route `phil_map_tile`, `/_map/tiles/{z}/{x}/{y}` avec le préfixe de la recette.
Le contrôleur prend la tuile au gabarit de `tiles.url` avec le client HTTP de Symfony et la conserve dans le pool de
cache de `tiles.proxy.cache` pendant `tiles.proxy.ttl` secondes ; les navigateurs peuvent la garder aussi longtemps.

Il ne prend que ce que contient la grille de la source — au zoom z, x et y de 0 à 2^z − 1, et z jusqu'à
`tiles.max_zoom` ; tout le reste reçoit la réponse 404 sans requête. La source dispose de `tiles.proxy.timeout`
secondes ; sa réponse est une image — PNG, JPEG ou WebP — d'au plus `tiles.proxy.max_bytes`, vérifié pendant le
téléchargement, sans redirections. Tout le reste reçoit la réponse 502 et n'est pas conservé, de sorte que la requête
suivante redemande. Le mandataire envoie son propre agent utilisateur et son propre en-tête `Accept` et rien de la
requête du visiteur.

Le gabarit par défaut est celui des tuiles standard d'OpenStreetMap. Leur politique d'utilisation demande un agent
utilisateur qui nomme le site et une mise en cache, et interdit le trafic lourd : elles conviennent au développement et
à un usage léger. Un site qui a un vrai trafic nomme un fournisseur de tuiles avec lequel il a une entente, ou sert une
archive PMTiles.

```yaml
phil_map:
    tiles:
        url: 'https://tiles.example.org/{z}/{x}/{y}.png'
        attribution: '© Example tiles, © OpenStreetMap contributors'
        proxy:
            user_agent: 'example.org maps (maps@example.org)'
            cache: cache.tiles
```

## Les miroirs du serveur de tuiles

Un serveur de tuiles à soi, ou celui d'un fournisseur, tourne souvent sur plusieurs hôtes. Un client à portée du client
HTTP de Symfony les nomme : `base_uri` est le premier demandé, et `retry_failed.base_uris` liste les autres, essayés à
tour de rôle, un par nouvel essai, lorsqu'une requête échoue. Le mandataire prend ce client comme
`tiles.proxy.http_client`, et lui demande `tiles.proxy.path`, un gabarit qui est un chemin plutôt qu'une adresse :

```yaml
framework:
    http_client:
        scoped_clients:
            tiles.client:
                base_uri: 'https://tiles-a.example.org'
                retry_failed:
                    max_retries: 2
                    delay: 200
                    base_uris: ['https://tiles-b.example.org', 'https://tiles-c.example.org']

phil_map:
    tiles:
        source: proxy
        url: 'https://tiles-a.example.org/osm/{z}/{x}/{y}.png'   # the template of direct tiles, and the grid's source
        attribution: '© Example tiles, © OpenStreetMap contributors'
        proxy:
            http_client: tiles.client
            path: '/osm/{z}/{x}/{y}.png'                         # a path: the client puts each host in front of it
            user_agent: 'example.org maps (maps@example.org)'
```

Le client résout le chemin contre l'hôte de chaque tentative, comme le dit la RFC 3986 :
`https://tiles-a.example.org/osm/3/4/2.png`, puis `https://tiles-b.example.org/osm/3/4/2.png`. Un chemin sans barre
oblique initiale va après le chemin de l'adresse de base, jusqu'à sa dernière barre oblique : `tiles/{z}/{x}/{y}.png`
sous `https://tiles.example.org/v2/` demande `https://tiles.example.org/v2/tiles/3/4/2.png`. Sans `tiles.proxy.path`, le
mandataire demande l'adresse de `tiles.url`, qui garde son hôte à chaque nouvel essai : un miroir n'est donc jamais
demandé.

`tiles.url` reste le gabarit que Leaflet reçoit lorsque `tiles.source` vaut `direct`, et `tiles.max_zoom` la grille hors
de laquelle le mandataire répond 404 ; le chemin ne sert qu'au mandataire et n'atteint jamais le navigateur. Le cache
conserve les tuiles sous le chemin.

Le chemin est lu par `TilePath` à la compilation du conteneur : il contient `{z}`, `{x}` et `{y}`, aucun schéma, aucun
`//` au début qui nommerait un hôte, aucune barre oblique inverse, aucun fragment, aucun segment `.` ni `..`, écrit tel
quel ou échappé, et seulement les caractères qu'un chemin et une requête peuvent contenir, de l'ASCII sans espaces.
Quel que soit l'hôte qui répond, son adresse est lue par `phil/url` avant la lecture de la tuile, comme l'est l'adresse
de `tiles.url` : une adresse IP, un hôte sans point, ou `localhost` sans `tiles.allow_localhost`, ne donne aucune
tuile, répondue par 502 et non conservée. Un nom d'utilisateur et un mot de passe dans une adresse de base sont ceux du
client : le client HTTP de Symfony les envoie dans un en-tête `Authorization` à cet hôte seulement.

Chaque tentative a le `timeout` du mandataire : une tuile peut occuper un worker pendant `max_retries + 1` fois
`tiles.proxy.timeout`, plus les délais entre les tentatives. Le mandataire ne suit aucune redirection, sur aucun hôte.
Avec `tiles.proxy.path` défini et un client sans adresse de base, chaque tuile est répondue par 502.

## Les tuiles directes

`DirectTiles` donne à Leaflet le gabarit lui-même, avec `referrerPolicy: no-referrer` et, sauf si `tiles.anonymous` est
désactivé, `crossOrigin: anonymous` : le navigateur n'envoie aucun témoin, et le serveur de tuiles doit répondre avec des
en-têtes CORS.

## Les archives PMTiles

Une archive PMTiles contient toutes les tuiles d'une région dans un seul fichier, lu par requêtes de plage : le site la
sert comme n'importe quel fichier statique, et aucun serveur de tuiles n'existe. `PmtilesLayer` est l'adaptateur du
bundle pour elle :

```yaml
phil_map:
    tiles:
        source: pmtiles
        pmtiles:
            url: /maps/region.pmtiles
            kind: vector        # raster: images; vector: vector tiles drawn in the browser
            attribution: '© OpenStreetMap contributors'
            max_zoom: 15
            flavor: light
```

L'archive est lue dans le navigateur par le paquet `pmtiles` pour une archive raster et par `protomaps-leaflet` pour une
archive vectorielle ; les deux sont facultatifs, ajoutés à l'import map par l'application :

```sh
php bin/console importmap:require pmtiles
php bin/console importmap:require protomaps-leaflet
```

Lorsque l'import map d'AssetMapper n'a pas le paquet, `PmtilesLayer` le dit dans le journal et la carte emploie les
tuiles passées par le mandataire. Dans le navigateur, le contrôleur retire les tuiles du mandataire avant que la carte
soit faite et ne les rend que si le paquet ne se charge pas.

## Une couche de base propre à l'application

Une autre source est un `BaseLayer` ; créez-en un alias :

```yaml
services:
    Phil\MapBundle\Application\Contract\BaseLayer: '@App\Maps\SatelliteTiles'
```
