<!-- phil-dev source-sha256=660ac801134a22725462d82b05ad20883c2060ce5aeed51cb97c7878f287a2f2 -->
# phil/roadmap-bundle

**Une feuille de route publique en colonnes maintenant, bientôt et plus tard, ordonnée par les appuis des idées
liées ; des éléments livrés avec leurs notes de version.**

phil/roadmap-bundle pose une feuille de route publique sur la boîte à idées de `phil/ideas-bundle`. Des éditeurs
planifient des **éléments** sur la feuille de route d'un tableau — un produit — en trois **colonnes** : ce qui se fait
**maintenant**, ce qui vient **bientôt**, ce qui viendra **plus tard**. Une feuille de route promet un ordre, jamais une
date.

Chaque élément **lie** les idées auxquelles il répond, 50 au plus, chaque idée à un seul élément. L'élément compte les
appuis de ses idées, et chaque colonne liste les plus appuyés d'abord : les votes restent ceux de la boîte à idées, sans
second système de vote. Les comptes suivent les événements des idées — un appui donné ou retiré, un doublon fusionné,
une idée supprimée.

Un élément est **livré** dans une version, avec l'adresse de ses notes, ou **abandonné** avec une raison publique ;
l'un comme l'autre peut être rouvert. Les éléments livrés, les plus récents d'abord, sont le journal de la feuille de
route. Avec phil/notifications-bundle, les auteurs des idées liées sont avisés quand leur idée entre sur la feuille de
route et quand son élément change de colonne, est livré ou abandonné ; l'événement d'un élément livré nomme ses idées,
pour que l'application avise aussi leurs partisans. Sur demande, les
**statuts des idées suivent** la feuille de route : en cours pour « maintenant », prévue pour « bientôt » et « plus
tard », faite une fois livrée.

Chaque changement est diffusé en événement PSR-14 qui ne porte que des identifiants. Aucun service ne garde d'état entre
deux requêtes ; tous tournent dans un worker.

## État

| Partie | État |
|---|---|
| `PhilRoadmapBundle` et sa configuration `phil_roadmap` | Implémenté et testé |
| Éléments planifiés, révisés, déplacés entre les colonnes maintenant, bientôt et plus tard, supprimés | Implémenté et testé |
| Éléments livrés avec une version et l'adresse de ses notes, abandonnés avec une raison, rouverts | Implémenté et testé |
| Idées de phil/ideas-bundle liées aux éléments, 50 au plus par élément, chaque idée à un seul élément, même quand deux éditeurs lient en même temps | Implémenté et testé |
| Colonnes ordonnées par les appuis des idées liées, tenues au pas des événements de la boîte à idées | Implémenté et testé |
| Statuts des idées liées qui suivent la feuille de route, sur demande | Implémenté et testé |
| Le magasin Doctrine ORM, et un magasin en mémoire pour les tests | Implémenté et testé |
| Comptes relus pour un tableau, et oubli d'un membre effacé | Implémenté et testé |
| Gabarits Twig de la feuille de route, d'un élément et des éléments livrés ou abandonnés, en anglais et en français | Implémenté et testé |
| Les auteurs des idées liées avisés par phil/notifications-bundle : idée liée, élément déplacé, livré, abandonné | Implémenté et testé |
| Contrôleurs | Non écrit : l'application affiche les gabarits depuis ses propres contrôleurs |
| Partisans avisés d'un élément livré | Non écrit : écoutez `ItemShipped` ; phil/ideas-bundle ne liste pas les partisans d'une idée |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, les tables. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Utiliser la feuille de route](doc/fr/roadmap.md) | Éléments et colonnes, liens aux idées et leurs comptes, livraison et abandon, statuts des idées, événements, effacement. |
| [Gabarits](doc/fr/templates.md) | Les gabarits Twig de la feuille de route, d'un élément et du journal, leurs variables et leurs blocs. |
| [Notifications](doc/fr/notifications.md) | Ce dont les auteurs des idées liées sont avisés, les types déclarés et leurs messages. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les événements, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et comment tester le code qui se sert de la feuille de route. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```sh
composer require phil/roadmap-bundle
```

```php
// config/bundles.php
Phil\IdeasBundle\PhilIdeasBundle::class => ['all' => true],
Phil\RoadmapBundle\PhilRoadmapBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_roadmap.yaml
phil_roadmap:
    editors: ['member-1']
```

```php
use Phil\RoadmapBundle\Domain\Enum\Horizon;

$item = $roadmap->plan('member-1', 'product', 'Dark mode', 'A dark theme for the editor.', Horizon::Next);
$links->link('member-1', $item->id(), $idea->id());
$roadmap->move('member-1', $item->id(), Horizon::Now);
$roadmap->ship('member-1', $item->id(), '2.4', 'https://example.com/releases/2.4');

$columns = $pages->columns('product');
$changelog = $pages->shipped('product');
```

## Prérequis

PHP 8.5 ou plus récent avec mbstring et l'extension URI, Symfony 8.2 ou plus récent, Doctrine ORM 3.8 ou plus récent
et phil/ideas-bundle.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
