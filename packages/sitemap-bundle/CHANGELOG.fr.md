<!-- phil-dev source-sha256=b7e919fde67a7d93be9af684a7b7d472242c6c010f7dc209bb55ce9ca518b849 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/sitemap-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Modifié

- [Venir de PrestaSitemapBundle](doc/fr/presta.md) dit ce qui ne se reprend pas : `--section`, `defaults` pour les pages
  qui ne sont pas des routes, et `--base-url` pour l'adresse des pages.

## 0.2.0-alpha - 2026-12-18

### Sécurité

- Les images d'un dossier privé quittent le plan de site : un service qui implémente `Contract\ImageVisibility`,
  autoconfiguré avec l'étiquette `phil_sitemap.image_visibility`, est interrogé sur chaque image de chaque page —
  routes, fournisseurs, écouteurs — et une image qu'il ne tient plus pour publique est retirée, même si l'image
  elle-même est encore publiée. Voyez [Les images des dossiers privés](doc/fr/pages.md#les-images-des-dossiers-privés).

### Ajouté

- `bytes_by_set`, 52 428 800 par défaut : un fichier est coupé aux octets du protocole comme aux `items_by_set` pages,
  au premier atteint, servi ou écrit. `phil:sitemap:dump` donne chaque fichier avec ses pages et ses octets, et une
  partie numérotée avec la limite qui l'a fermée.
- `Contract\ExcludableFromSitemap` : l'équipe éditoriale retire la page d'une fiche du plan de site tout en la gardant
  publiée et indexable ; `SitemapRecords::add()` et `PopulateSitemap::addRecord()` en tiennent compte.
- `/robots.txt`, par les routes de `config/robots.php` : les groupes de `robots.groups`, vérifiés à la construction du
  conteneur, puis la ligne `Sitemap` de l'hôte demandé, si bien que chaque domaine annonce son propre index.

### Modifié

- `lastmod: now` est le moment où le conteneur a été construit, le dernier déploiement, et non plus l'heure de chaque
  requête : le XML, son `Last-Modified` et son `ETag` restent les mêmes entre deux visites, et un moteur de recherche
  n'apprend pas à ignorer les dates du site. `RouteUrlProvider` prend ce moment en troisième argument. Voyez
  [Dernière modification](doc/fr/pages.md#dernière-modification).
- Exige `phil/sitemap` 0.2, pour les octets d'un fichier et `Url::withImages()`.

## 0.1.3-alpha - 2026-12-16

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel` et `symfony/routing` en 8.2.2 : les versions de sécurité de
  Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621`.

## 0.1.2-alpha - 2026-12-11

### Ajouté

- La page d'une fiche que la personne qu'elle concerne garde hors des moteurs de recherche reste hors du plan de site :
  `SitemapRecords::add()` pour un fournisseur et `PopulateSitemap::addRecord()` pour un écouteur ajoutent la page d'une
  fiche sauf si elle implémente `HasIndexingConsent` de phil/indexing-consent, désormais suggéré, et vaut `not_indexed`
  ou `unlisted`. Voir [Les fiches gardées hors des moteurs de recherche](doc/fr/pages.md#les-fiches-gardées-hors-des-moteurs-de-recherche).
- L'option `precompress`, `false` par défaut : `phil:sitemap:dump` écrit aussi les copies Brotli, Zstandard ou gzip de
  chaque fichier XML par le `CompressorInterface` de symfony/asset-mapper, désormais suggéré, pour un serveur Web qui
  sert des fichiers précompressés. `DumpSitemapsCommand` prend le compresseur en dernier argument. Voir
  [Précompressé](doc/fr/serving-and-dumping.md#précompressé).

### Modifié

- L'écriture supprime aussi les copies `.br`, `.zst` et `.gz` des fichiers d'une écriture précédente, celles de l'index
  comprises, que la nouvelle n'écrit pas.
- Un test d'un répertoire où l'on ne peut écrire est sauté quand les tests s'exécutent sous un utilisateur qui y écrit
  quand même, comme root dans un conteneur.

## 0.1.1-alpha - 2026-11-11

### Ajouté

- L'option `allow_localhost`, `false` par défaut, aussi le paramètre de conteneur `phil_sitemap.allow_localhost` :
  `true`, en développement et en test, permet que les pages des routes, l'index servi et `phil:sitemap:dump` soient sur
  `localhost` ou sous `.localhost`. `RouteUrlProvider`, `SitemapController` et `DumpSitemapsCommand` la prennent comme
  dernier argument.

### Modifié

- Le paquet exige `phil/sitemap` 0.1.1, qui lit les adresses par `phil/url` : une page sur `localhost`, sous
  `.localhost` ou sur une adresse IP est refusée, sauf si `allow_localhost` permet les deux premiers.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `RouteUrlProvider` : l'option `sitemap` des routes — `true`, ou `priority`, `changefreq`, `lastmod` et `section` —,
  les routes localisées comme alternatives `hreflang` ; `InvalidRouteOption`.
- `Sitemaps` : chaque `UrlProvider`, autoconfiguré après `RouteUrlProvider`, puis l'événement `PopulateSitemap`.
- `PhilSitemapBundle` et la configuration `phil_sitemap` : `default_section`, `items_by_set`, `dump_directory`,
  `route_options`, `cache_max_age` et `defaults` (`priority`, `changefreq`, `lastmod`). `defaults.priority` prend des
  pas de 0,1, `defaults.lastmod` « now » ou une date, et `default_section` une section valide : une valeur que les pages
  ne pourraient pas prendre est refusée à la construction du conteneur.
- `SitemapController` : `/sitemap.xml` et `/sitemap.{name}.xml`, dans `config/routes.php` ; `/sitemap.{name}.xml`
  construit la seule section à laquelle appartient le fichier, lue par `Sitemap::sectionOfFile()`. Le plan de site
  servi est `public` avec un `max-age` de `cache_max_age` (3600 par défaut), porte le `lastmod` le plus récent de ses
  pages comme `Last-Modified` et un `ETag`, et répond `304` à une requête qui le détient.
- `phil:sitemap:dump`, avec `--gzip` et `--base-url`. Elle construit le plan de site avant de toucher un fichier, écrit
  chaque fichier sous un nom temporaire et le renomme à sa place, l'index en dernier, puis retire les fichiers de
  l'export précédent qu'elle n'a pas : un fournisseur qui échoue laisse l'export précédent entier, et une écriture qui
  échoue est une erreur qui garde l'index précédent. Elle refuse d'écrire un index sous `http://localhost`, l'adresse
  du routeur en ligne de commande quand `framework.router.default_uri` n'est pas réglé et qu'aucun `--base-url` n'est
  donné.
- La documentation dans `doc/`, indexée par le README, dont l'exemple de configuration est présenté comme tel, à part
  des valeurs par défaut.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
