<!-- phil-dev source-sha256=d66eb8f2fb5cddf69082a33fd2f64e9f424a75f1ead7bd1f839f240f6f7656f6 -->
# Plans de site et inspection

## Plans de site

`sitemaps()` liste les plans de site soumis pour une propriété ; avec l'adresse d'un index de plans de site de la
propriété, les plans de site que liste cet index. Chaque `Sitemap` donne son adresse, son type, quand il a été soumis et
lu pour la dernière fois, si Google le lit encore (`pending`), s'il est un index, ses nombres d'avertissements et
d'erreurs, et son contenu : pour chaque sorte — pages Web, images, vidéos, actualités — les adresses soumises et, quand
Google le dit encore, celles indexées. `isHealthy()` est vrai quand Google n'a trouvé ni avertissement ni erreur.

Le paquet ne fait que lire : il ne soumet ni ne supprime aucun plan de site.

## Inspecter une adresse

```php
$inspection = $client->inspect($property, 'https://example.com/blog/post', 'fr-CA');

$inspection->isIndexed();           // the verdict is PASS
$inspection->blockedBy()?->explain(); // the rule that keeps the page out, and where to change it
$inspection->canonicalDiffers();    // Google chose another canonical address than the page declares
```

L'adresse doit être l'une de celles de la propriété, lue par phil/url ; la langue des messages de Google, une étiquette
BCP 47, est facultative. `UrlInspection` garde les états tels que Google les nomme — `verdict`, `coverageState`,
`robotsTxtState`, `indexingState`, `pageFetchState` —, la dernière exploration et sous quelle identité (`MOBILE`,
`DESKTOP`), les adresses canoniques que la page déclare et que Google a choisie, les plans de site et les pages qui
renvoient à l'adresse, et le lien vers la même inspection dans Search Console.

### Pourquoi une page n'est pas indexée

`blockedBy()` nomme la règle qui tient la page à l'écart, robots.txt d'abord, puisqu'une page que Google ne peut pas
explorer cache les autres règles :

| `CrawlBlock` | Quand | Où le changer |
|---|---|---|
| `RobotsTxt` | robots.txt interdit la page : Google ne l'explore pas | La règle `Disallow` de robots.txt qui correspond à son chemin |
| `MetaTag` | `<meta name="robots" content="noindex">` : Google l'explore et la laisse de côté | La balise de la page |
| `HttpHeader` | `X-Robots-Tag: noindex` : Google l'explore et la laisse de côté | L'en-tête qu'envoie le serveur |

`explain()` le dit en une phrase qu'un administrateur lit, en anglais. Null veut dire aucune règle de ce genre : une page
peut encore être laissée de côté pour une autre raison, que `coverageState` donne dans les mots de Google.

### Une à la fois

Google compte les inspections, environ 2 000 par jour et 600 par minute pour une propriété, et les destine à une adresse
à la fois, depuis une page d'administration. Le paquet n'offre aucune inspection en masse.
