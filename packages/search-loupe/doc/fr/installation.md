<!-- phil-dev source-sha256=8909174214839764d164752e78c286974baa57b61d13cbffc19f750e5671fae8 -->
# Installation

| Prérequis | Version | Pourquoi |
|---|---|---|
| PHP | 8.5 ou plus récent | Le plancher que déclare le paquet |
| `pdo_sqlite`, `mbstring` | SQLite 3.35 ou plus récent | Ce que Loupe requiert |
| `loupe/loupe` | ^1.1 | Les index |
| `symfony/filesystem`, `symfony/lock` | ^8.2 | Le fichier des champs écrit et les anciens répertoires supprimés ; le verrou de chaque index |
| `phil/search-bundle` | ^0.1 ou ^0.2 | Le port `SearchIndex`, et le bundle qui enregistre l'adaptateur |

```sh
composer require phil/search-loupe
```

`loupe/loupe` requiert `wamania/php-stemmer`, qui requiert `joomla/string`, sous GNU GPL 2.0 ou plus récente. Une
application qui installe ce paquet l'installe aussi ; le code propre à ce paquet, et celui de Loupe, sont sous licence
MIT.

## Choisir l'adaptateur

```yaml
# config/packages/phil_search.yaml
phil_search:
    adapter: loupe
    loupe:
        directory: '%kernel.project_dir%/var/loupe'   # a directory per index
```

`phil/search-bundle` enregistre `LoupeIndex` comme son `SearchIndex` quand ce paquet est installé ; `adapter: loupe`
sans lui est refusé à la construction du conteneur. L'application doit pouvoir écrire dans le répertoire, qui doit
rester sur un volume persistant ; le supprimer vide les index, que `phil:search:reindex` remplit de nouveau.

Sans le bundle, l'adaptateur est une classe comme une autre :

```php
use Loupe\Loupe\LoupeFactory;
use Phil\SearchLoupe\LoupeIndex;

$index = new LoupeIndex(new LoupeFactory(), '/srv/search');   // or no directory: in memory
```

Le verrou de chaque index est un fichier flock dans son répertoire. Des processus qui écrivent dans un même répertoire
depuis plusieurs hôtes donnent une `LockFactory` dont ils partagent le magasin, en troisième argument ;
`phil/search-bundle` n'en donne aucune.

Un journal PSR-3, le quatrième argument, `logger:`, apprend qu'un ancien répertoire n'a pu être supprimé après une
reconstruction ; `phil/search-bundle` donne le service `logger` quand il y en a un.
