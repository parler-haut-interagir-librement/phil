<!-- phil-dev source-sha256=9a50e7add4fd4670f249bc8eabdb5d7f8c92b7f53cb31703d5b1075e971cf59c -->
# Copier les chiffres

Google garde seize mois de chiffres de Search Console, et compte chaque requête contre un quota. `DailyCopy` les copie
dans le magasin, une propriété à la fois, pour que l'historique dure plus longtemps que celui de Google et qu'un tableau
de bord lise ses propres tables.

## Ce qu'une copie lit

Pour chaque type de recherche de la propriété, une copie lit les jours depuis celui qui suit le dernier jour définitif
gardé jusqu'à hier — l'hier de Search Console, sur la côte du Pacifique. La première copie lit les `initial_days`
jusqu'à hier, tout comme une copie arrêtée plus longtemps que cela.

Elle interroge Google deux fois par type de recherche :

1. les totaux, groupés par jour seulement : clics, impressions, taux de clics et position moyenne de chaque jour, en
   comptant les requêtes rares que Google laisse hors des lignes détaillées ;
2. les lignes détaillées, groupées par jour et selon les `dimensions` de la propriété, page après page, les plus
   cliquées d'abord, jusqu'à ce que `max_rows` lignes soient lues. Sans dimension, cette requête n'est pas faite.

Les deux demandent l'état de données `all`, pour que les derniers jours viennent aussi.

## Ce qu'une copie garde

Chaque jour de la plage est écrit en entier : ses totaux et ses lignes détaillées remplacent ce que le magasin en
gardait, dans une seule transaction avec Doctrine. Un jour sans impression n'a pas de ligne dans la réponse de Google ;
il est gardé avec des zéros, pour que la copie suivante sache qu'elle l'a lu.

Les clés d'une ligne sont gardées telles que Google les a données — une adresse de page n'est pas normalisée, une
requête n'est pas ramenée en minuscules —, avec le nom de leur dimension, la date parmi elles. Les lignes que Google
masque par respect de la vie privée ne sont pas reconstituées.

## Les journées provisoires

Google recompte les deux ou trois derniers jours avant de les fermer. Une copie les garde, marqués `provisional`, et la
copie suivante commence le jour qui suit le dernier jour définitif : elle relit les journées provisoires et les
remplace. Un jour définitif n'est jamais relu.

`TypeCopy::lastFinalDay` dit où commencera la copie suivante ; `FigureStoreInterface::lastFinalDay()` donne la même
chose depuis le magasin.

## Les lignes détaillées coupées à la limite

Les lignes détaillées d'une plage viennent les plus cliquées d'abord : quand `max_rows` les coupe, les lignes laissées
de côté sont les moins cliquées de toute la plage, et `TypeCopy::truncated` le dit. Les totaux de chaque jour ne sont
jamais coupés.

## Lancer une copie

| Comment | Ce que cela fait |
|---|---|
| L'horaire `phil_search_console` de Symfony Scheduler | Envoie un `CopySearchConsole` qui nomme chaque propriété dont le `schedule` est actif, tous les `every` à partir de `from`. Lancez `messenger:consume scheduler_phil_search_console`. |
| `CopySearchConsole` envoyé sur un bus | `CopySearchConsoleHandler` copie la propriété qu'il nomme. |
| `bin/console phil:search-console:copy [property…]` | Copie les propriétés nommées, ou toutes, tout de suite, et dit ce que chacune a écrit. |
| `DailyCopy::copy($name)` | La même chose, depuis le code de l'application. |

Le message porte le nom de la propriété, rien d'autre. Le *handler* fait échouer un message pour de bon quand un nouvel
essai ne le réparerait pas — une propriété qui n'est plus configurée, une clé que Google refuse, un consentement retiré,
une requête que Google refuse sans demander de réessayer —, et laisse Messenger réessayer quand un quota est épuisé ou
que Google est injoignable. Les jours écrits avant un échec restent.

## Oublier une propriété

`FigureStoreInterface::forget($name)` retire tous les chiffres d'une propriété, tous les types de recherche : après que
son propriétaire a retiré l'accès, par exemple. La configuration nomme les propriétés ; en renommer une repart de zéro
pour ses chiffres.

## Les widgets

Quand `phil/reporting-bundle` est installé, chaque propriété dont `widgets` est actif donne à ses tableaux de bord :

| Clé | Sorte | Ce qu'elle montre |
|---|---|---|
| `search_console.<property>.clicks` | Mesure | Les clics de la période. |
| `search_console.<property>.impressions` | Mesure | Les impressions de la période. |
| `search_console.<property>.ctr` | Mesure, pourcentage | Les clics divisés par les impressions de la période. |
| `search_console.<property>.position` | Mesure | La position moyenne, chaque jour pondéré par ses impressions. |
| `search_console.<property>` | Série | Les clics et les impressions jour par jour ; un jour non copié n'a pas de valeur. |

Ils montrent la recherche web quand elle est copiée, le premier type de recherche sinon. Une période couvre les jours de
Search Console par leurs dates, de la date de son début à la date de sa dernière seconde dans le fuseau horaire du
tableau de bord : le 1er décembre du tableau de bord est le 1er décembre de Search Console. Une série plus longue que ce
que tient un graphique montre ses 500 derniers jours.

```yaml
# config/packages/phil_reporting.yaml
phil_reporting:
    dashboards:
        seo:
            title: Search
            widgets:
                - { metric: search_console.site.clicks, compare: true }
                - { metric: search_console.site.position }
                - { series: search_console.site, chart: line }
```
