<!-- phil-dev source-sha256=38c1aae6123b2c0bb003b2c11ddda0a97ba0baf2d7d496240cfb9464fd9bd820 -->
# Transferts

## Tirer un paquet

`PackagePuller::pull($source, $roots, $depth)` demande à l'export d'une source configurée le paquet de ces éléments,
`GET <url>?root[0]=page:42&depth=3` avec `Authorization: Bearer <jeton>`. La requête passe par phil/safe-http : les
adresses privées et réservées sont refusées, chaque redirection est vérifiée, le jeton ne quitte jamais le schéma,
l'hôte et le port de la source, et la lecture s'arrête à 64 Mio et aux durées configurées. Le jeton est réutilisable et
ouvre l'export de la source : il ne voyage qu'en HTTPS. La configuration refuse un export en `http`, et le client le
vérifie de nouveau juste avant l'envoi, sauf pour une source sur `localhost` ou un nom sous `.localhost` avec
`allow_localhost`, où le jeton ne traverse aucun réseau. La réponse doit être `200` en `application/json`, entière :
sinon `PullFailed`, et rien n'est gardé.

```sh
bin/console phil:content-transfer:pull site-a page:42 page:43 --depth=2
```

## Recevoir un fichier

`ContentTransfers::receive($json, $source, $expectedOrigin)` prend un paquet que le site source a écrit dans un
fichier.

```sh
bin/console phil:content-transfer:receive package.json --origin=site-a.example
```

## Ce qui est cru

Un paquet est lu par `PackageJson::decode()` de la bibliothèque, sans confiance : sa taille, sa profondeur, ses
éléments, ses adresses sur le site source et les octets de ses médias, vérifiés contre leur taille et leur SHA-256. Un
paquet tiré d'une source, ou reçu avec `--origin`, doit porter l'identifiant de ce site, sinon `ForeignPackage` le
refuse : la table des correspondances est tenue par site source, et un paquet qui nommerait un autre site mettrait à
jour les enregistrements venus de lui.

Le paquet est gardé tel que reçu, avec son SHA-256, et relu de la même façon avant son aperçu et son import.

## Prévisualiser et importer

```sh
bin/console phil:content-transfer:import 01JD5Z… --dry-run
bin/console phil:content-transfer:import 01JD5Z…
```

`ContentTransfers::preview()` donne, élément par élément, ce que l'import ferait — créer, mettre à jour, garder, lier,
laisser, manquant, non résolu — et les liens qui pointeront encore vers le site source ; il n'écrit rien.
`ContentTransfers::import()` l'applique selon les règles configurées, ou d'autres données, inscrit dans le reçu combien
d'éléments a eu chaque action et combien de liens sont restés, puis libère le paquet sauf si `keep_packages` est true.
Un paquet libéré se tire de nouveau pour être importé de nouveau : la table des correspondances en fait une mise à
jour.

Un import écrit ce que contient son paquet, même par-dessus une version plus récente. La commande avertit quand un
paquet exporté plus tard a été importé du même site. Elle compare les paquets, pas les pages : lisez l'aperçu avant de
continuer. `ContentTransfers::newerExport()` donne à l'application l'instant de cet export plus récent.

## L'export

Le site source répond à `GET /content-transfer/export?root[]=page:42&depth=2` :

- sans un jeton qu'il connaît — l'en-tête `Authorization: Bearer <jeton>`, un des `export.tokens` de 32 octets ou
  plus, comparés en temps constant —, `401` avec `WWW-Authenticate: Bearer` et aucun corps ;
- sans racine, avec une racine qui n'est pas `genre:id`, un élément que le site source ne donne pas, ou une profondeur
  qui n'est pas un entier de 0 à `max_depth`, ou un paquet de plus de 10 000 éléments ou dont les fichiers médias
  dépassent `max_bytes` en base 64, `400` avec la raison en texte brut ;
- sinon `200`, le paquet en JSON, jamais mis en cache.

Sans `depth`, l'export suit les références jusqu'à `max_depth`. Le site source ne donne que les éléments qui peuvent le
quitter : l'export suit ce que `load()` rend.
