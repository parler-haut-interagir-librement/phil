<!-- phil-dev source-sha256=7fecea011a79c95b257faefa0c11f54e2a727c81c19b50497b182bab311c9504 -->
# phil/search-console-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/search-console-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/search-console-bundle)

**Copiez chaque jour les chiffres de Google Search Console dans votre base de données avec Symfony : identifiants par
propriété, exécution par Scheduler, journées provisoires remplacées, widgets de tableau de bord.**

phil/search-console-bundle intègre `phil/search-console` à Symfony. Google garde seize mois de chiffres de Search
Console et compte chaque requête contre un quota : le bundle les **copie** dans la base de données de l'application,
jour après jour, pour qu'un tableau de bord lise ses propres tables et que l'historique dure plus longtemps que celui de
Google.

Chaque **propriété** de la configuration — une propriété de domaine, `sc-domain:example.com`, ou un préfixe d'adresse —
porte ses propres **identifiants** : la clé JSON d'un compte de service de Google Cloud que le propriétaire du site a
ajouté comme utilisateur, le jeton d'actualisation d'une personne, ou un fournisseur de jetons de l'application pour les
consentements qu'elle garde elle-même. Les clés viennent de variables d'environnement ou de secrets, et ne sont lues que
quand une copie en a besoin.

Une **copie** lit, pour chaque type de recherche, les jours depuis celui qui suit le dernier jour définitif gardé — ou
les jours de la première copie — jusqu'à hier, le jour de Search Console sur la côte du Pacifique. Elle garde les totaux
de chaque jour, lus groupés par jour seulement pour qu'ils comptent les requêtes rares que Google laisse de côté, et les
lignes détaillées des dimensions configurées — requête et page par défaut —, leurs clés telles que Google les a
données. Les derniers jours sont **provisoires** : ils sont gardés, marqués, et remplacés à la copie suivante ; un jour
définitif n'est jamais relu. Symfony Scheduler lance la copie chaque jour dans un *worker* de Messenger, et
`phil:search-console:copy` la lance tout de suite.

Quand `phil/reporting-bundle` est installé, chaque propriété donne à ses tableaux de bord quatre **mesures** — clics,
impressions, taux de clics et position moyenne sur la période — et une **série** de clics et d'impressions jour par
jour, lues dans les chiffres copiés, jamais chez Google.

L'écran de consentement d'OAuth, l'inspection d'adresses et les plans de site restent à l'application, qui appelle le
client de la bibliothèque que le bundle construit pour chaque propriété.

## État

| Partie | État |
|---|---|
| `PhilSearchConsoleBundle` et sa configuration `phil_search_console` | Implémenté et testé |
| Identifiants par propriété : compte de service, jeton d'actualisation ou fournisseur de jetons de l'application | Implémenté et testé |
| `DailyCopy` : jours depuis le dernier jour définitif, journées provisoires remplacées, totaux et lignes détaillées, lignes coupées à la limite | Implémenté et testé |
| Les chiffres dans Doctrine DBAL (deux tables, ajoutées au schéma de l'ORM) ou en mémoire ; `forget()` d'une propriété | Implémenté et testé |
| L'horaire `phil_search_console` de Symfony Scheduler, le *handler* de `CopySearchConsole`, `phil:search-console:copy` | Implémenté et testé |
| Les mesures et la série de chaque propriété pour `phil/reporting-bundle` | Implémenté et testé |
| L'écran de consentement OAuth et le rangement chiffré des jetons d'actualisation ; un adaptateur Bing Webmaster Tools | Non écrit |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, les tables. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Copier les chiffres](doc/fr/copying.md) | Ce qu'une copie lit et garde, les journées provisoires, l'horaire, la commande et les widgets. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les étiquettes à compléter, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests du bundle. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\SearchConsoleBundle\PhilSearchConsoleBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_search_console.yaml
phil_search_console:
    properties:
        site:
            site_url: 'sc-domain:example.com'
            service_account:
                key: '%env(file:SEARCH_CONSOLE_KEY_FILE)%'
```

```sh
bin/console doctrine:migrations:diff            # the two tables of the figures
bin/console phil:search-console:copy            # the first copy, now
bin/console messenger:consume scheduler_phil_search_console   # then each day
```

## Prérequis

PHP 8.5 ou une version plus récente, et Symfony 8.2 ou une version plus récente avec Doctrine DBAL 4. Symfony Messenger
et Scheduler lancent la copie quotidienne, Symfony Console la commande, et `phil/reporting-bundle` montre les widgets,
chacun quand il est installé.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
