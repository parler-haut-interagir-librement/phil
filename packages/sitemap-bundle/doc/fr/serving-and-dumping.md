<!-- phil-dev source-sha256=bf5a8a14b0fec05fa316b7cdd24fd0865a90b6d81d0c60f38cf9e50efe6891df -->
# Servir et écrire

## Servi

`/sitemap.xml` est l'index : une entrée par fichier, à son adresse `/sitemap.{name}.xml` sur l'hôte de la requête,
avec le `lastmod` le plus récent de ses pages. `/sitemap.{name}.xml` construit seulement la section à laquelle
appartient le fichier — `news` pour `news` et pour `news_1` — et répond avec ses pages ; un fichier que le plan de
site n'a pas donne un `404`. Les deux sont en `application/xml`.

Chaque réponse porte ce qui permet à un cache de la garder :

| En-tête | Valeur |
|---|---|
| `Cache-Control` | `public, max-age=<cache_max_age>` ; privée et gardée par aucun cache quand `cache_max_age` vaut `0` |
| `Last-Modified` | le `lastmod` le plus récent des pages qu'elle liste, quand l'une a un `lastmod` |
| `ETag` | une empreinte du XML |

Une requête qui détient déjà la réponse — `If-None-Match` ou `If-Modified-Since` — reçoit un `304` sans corps. Un
mandataire inverse ou un CDN devant le site répond alors à la plupart des explorations sans que le plan de site soit
construit.

C'est la construction qui coûte. L'index demande chaque page à chaque fournisseur, un fichier à chaque fournisseur de
sa section, et les pages des routes lisent toute la collection de routes, que le routeur charge depuis ses ressources
à chaque requête. Le routeur garde la collection une fois chargée, tant qu'il vit : `RouteUrlProvider` la lui demande
donc chaque fois et n'en garde aucune copie à lui. Un worker de longue durée la charge une seule fois.
**Un site en production qui a plus de quelques centaines de pages écrit son plan de site en fichiers** et laisse le
serveur Web servir les fichiers, en laissant les routes non importées ou en solution de repli.

## Écrit

```bash
bin/console phil:sitemap:dump                          # into dump_directory
bin/console phil:sitemap:dump var/sitemap --gzip
bin/console phil:sitemap:dump --base-url=https://cdn.example.com
```

| Écrit | |
|---|---|
| `sitemap.{name}.xml` | un par fichier ; `sitemap.{name}.xml.gz` avec `--gzip` |
| `sitemap.xml` | l'index, jamais compressé, qui pointe vers les fichiers sous l'URL de base |
| `*.xml.br`, `*.xml.zst`, `*.xml.gz` | avec `precompress: true`, les copies compressées de chaque fichier XML, pour le serveur Web |

L'URL de base est celle du routeur — `framework.router.default_uri` — sauf si `--base-url` en donne une autre. En
ligne de commande, le routeur ne connaît aucun hôte à lui : **sans `default_uri` et sans `--base-url`, la commande
refuse d'écrire**, puisque l'index enverrait les moteurs de recherche vers `http://localhost`.

Rien n'est écrit avant que le plan de site soit construit : un fournisseur qui échoue — une base de données en panne,
une mauvaise option de route — laisse l'écriture précédente entière. Chaque fichier est ensuite écrit sous un nom
temporaire à côté de sa place, puis renommé, l'index en dernier : un robot d'exploration ne lit jamais un demi-fichier,
ni un index qui nomme un fichier pas encore là. Une écriture qui échoue — un disque plein, un répertoire non
inscriptible — arrête la commande avec une erreur, supprime les fichiers temporaires et garde l'index précédent. Enfin,
les fichiers `sitemap.*.xml` d'une écriture précédente que la nouvelle n'a pas sont supprimés, avec leurs copies
`.br`, `.zst` et `.gz` et celles de l'index : une section disparue ne laisse aucun fichier derrière elle et un serveur
Web n'envoie jamais une vieille copie ; les autres fichiers du répertoire restent. Un déploiement lance l'écriture une
fois la version en place.

## Précompressé

Un serveur Web qui sert des fichiers précompressés envoie `sitemap.xml.br` à un robot qui accepte Brotli, sans
compresser à chaque requête. Avec `precompress: true`, l'écriture passe chaque fichier XML au `CompressorInterface` de
symfony/asset-mapper, qui en écrit les copies au niveau le plus fort, dans les formats de
`framework.asset_mapper.precompress.formats` ou dans chaque format que le système prend en charge :

```yaml
framework:
    asset_mapper:
        precompress:
            formats: [brotli, zstandard, gzip]

phil_sitemap:
    precompress: true
```

Les copies sont écrites à côté du fichier temporaire et renommées à leur place avant lui : une copie n'est jamais plus
vieille que son fichier. Un compresseur qui échoue, une commande `brotli` ou `zstd` absente, arrête l'écriture comme
une écriture qui échoue. Une section déjà compressée par `--gzip` ne l'est pas de nouveau. Caddy sert les copies avec
`file_server { precompressed br zstd gzip }`.

L'option demande symfony/asset-mapper, avec AssetMapper activé : sans lui, le conteneur refuse de se construire.
