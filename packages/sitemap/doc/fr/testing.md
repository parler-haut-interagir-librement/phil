<!-- phil-dev source-sha256=7636d39c78d840dba00e3eb32d1be71e6b90bd1e173104e6a6d64cffeb8f8a79 -->
# Tests

| Domaine | Ce qui est couvert |
|---|---|
| `Url`, `Alternate`, `Image`, `ChangeFrequency` | Chaque champ et ses bornes, les adresses refusées, les graphies de `hreflang`, les images d'une page, celles que garde `withImages()` |
| `Sitemap` | Les pages par section, une seule section, les fichiers et les parties numérotées, coupés à leurs pages ou à leurs octets, les bornes d'un fichier, les sections refusées |
| `XmlWriter` | Le XML exact d'un fichier et d'un index, l'échappement, un index sans dates, une entrée d'index qui n'est pas une adresse, un `lastmod` avec son décalage, une adresse accentuée encodée |

```sh
vendor/bin/phpunit packages/sitemap/tests
```

## Bancs d'essai

`XmlWriterBench` écrit des fichiers de 1 000, 10 000 et 50 000 pages, simples ou avec variantes et images. Depuis la
racine du monodépôt :

```sh
composer bench -- packages/sitemap/tests/Benchmark
```
