<!-- phil-dev source-sha256=c137ed5b9a7c5b88fa385db2c7d71190386d80bb49a61490b49f1bb6e4f0128d -->
# phil/carpool-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/carpool-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/carpool-bundle)

**Les participants vont ensemble à un événement : trajets aller et retour au partage des frais plafonné, places données
par la personne au volant, liste d'attente, aucune adresse affichée.**

phil/carpool-bundle est un bundle Symfony pour les personnes qui vont au même événement : un congrès, une fin de semaine
de jeu, un atelier. Une personne au volant offre un trajet aller, un retour, ou les deux à la fois ; une autre demande
des places ; la première accepte ou refuse. Une demande ne réserve rien : les places sont données à l'acceptation, et
jamais deux fois.

Il demande peu et montre encore moins. Tous les participants lisent le **quartier** de départ ; seuls la personne au
volant et les passagers acceptés lisent le **point de rencontre**. Un passager lit combien de places sont prises, jamais
par qui. Aucune adresse, aucun numéro de téléphone et aucun besoin personnel n'est demandé : la personne au volant coche
ce que sa voiture offre, et les membres s'écrivent par la messagerie du site. Tout est supprimé 14 jours après
l'événement, par l'horaire qu'active la recette Flex.

Les **frais se partagent** : un trajet coûte ses kilomètres au taux que vous choisissez, divisés entre toutes les
personnes à bord, celle au volant comprise. Les places ne demandent jamais plus. Les montants sont indicatifs ; le bundle ne prend aucun paiement.

Une personne sans trajet peut s'inscrire à la **liste d'attente**. L'équipe de l'événement la lit et propose des places ;
la personne répond d'abord, puis celle au volant. Les personnes au volant lisent combien de gens attendent, jamais qui.
On quitte la liste quand on veut, et automatiquement dès qu'on est accepté dans une voiture.

## État

| Partie | État |
|---|---|
| Trajets aller et retour, offerts ensemble au besoin, point de rencontre gardé pour les passagers acceptés | Fait et testé |
| Places demandées, acceptées, refusées, rendues, un refus annulé ; un trajet par personne et par sens | Fait et testé |
| Frais partagés jusqu'à un taux au kilomètre pour toute la voiture, la personne au volant gardant sa part | Fait et testé |
| Liste d'attente, et places proposées par l'équipe de l'événement | Fait et testé |
| Recherche par quartier, triée par distance avec un géocodeur de `phil/geo` | Fait et testé |
| Membres qui se sont bloqués tenus à l'écart, avec `phil/user-blocks-bundle` | Fait et testé |
| Notifications avec `phil/notifications-bundle`, messages avec `phil/conversation-bundle` | Fait et testé |
| Purge après l'événement, par commande, par message ou à l'horaire | Fait et testé |
| Export et effacement avec `phil/privacy-bundle` | Fait et testé |
| Pages sans JavaScript, en anglais et en français | Fait et testé |
| La recette Flex : le bundle, sa configuration avec la purge quotidienne, ses routes | Fait et testé |
| Le stockage sur MySQL 8.4 et PostgreSQL 17 | Fait et testé |
| Stationnement, péages et traversiers ajoutés aux frais d'un trajet | Prévu |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, les tables, les routes et qui entre. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Trajets](doc/fr/rides.md) | Offrir, demander, accepter, les frais, la recherche. |
| [La liste d'attente](doc/fr/waiting-list.md) | Qui y est, qui la lit, comment une place se propose. |
| [Vie privée](doc/fr/privacy.md) | Qui lit quoi, les blocages, la purge, l'export et l'effacement. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports, les événements, les notifications, les gabarits. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et les serveurs que lisent ses tests d'intégration. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```sh
composer require phil/carpool-bundle
```

La recette Flex inscrit le bundle, écrit `config/packages/phil_carpool.yaml` avec la purge quotidienne et monte les
pages sous `/carpool`. Un [voter](doc/fr/installation.md#qui-entre) dit ensuite qui participe. Les services
s'utilisent comme ci-dessous :

```php
use Phil\CarpoolBundle\Application\CarpoolEvents;
use Phil\CarpoolBundle\Application\Rides;
use Phil\CarpoolBundle\Application\Seats;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Model\Area;
use Phil\CarpoolBundle\Domain\ValueObject\RideOffer;
use Phil\Money\Currency;
use Phil\Money\Money;

$zone = new DateTimeZone('America/Toronto');
$events->save('spring-2027', 'Spring Days 2027', 'Trois-Rivières', 'America/Toronto', new DateTimeImmutable('2027-04-10 09:00', $zone), new DateTimeImmutable('2027-04-11 18:00', $zone));

$ride = $rides->offer('spring-2027', $driverId, Direction::ToEvent, new RideOffer(
    new DateTimeImmutable('2027-04-10 06:30', $zone),
    new Area('Rosemont, Montréal'),
    'In front of the library, on the side of the park',
    seats: 3,
    kilometers: 140,
    contribution: Money::ofDecimal('10.00', Currency::of('CAD')),
));

[$request] = $seats->ask($ride->id, $passengerId);
$seats->accept($request->id, $driverId); // the passenger reads the meeting point from now on
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-mbstring`, Symfony 8.2 ou une version plus récente, et Doctrine ORM 3.8 ou
une version plus récente.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
