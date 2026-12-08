<!-- phil-dev source-sha256=58ef07b3964e2cb9568a7678cd9683e74b71be38f48c50fb23fd7a2cfb5e23bf -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/sitemap-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.2-alpha.

Tests seulement.

### Modifié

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
