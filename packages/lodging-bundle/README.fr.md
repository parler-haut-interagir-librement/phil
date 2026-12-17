<!-- phil-dev source-sha256=c2fc302b5df45270f63e030ecb151fab4a7b0e001e7356635ca85841d3daa2c0 -->
# phil/lodging-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/lodging-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/lodging-bundle)

**L'hébergement d'un événement dans Symfony : chambres et lits comme ressources de réservation, colocataires mutuels
placés par affectation, blocs de chambres rendus à leur date, liste d'hébergement réduite, et chaque séjour purgé
après l'événement.**

phil/lodging-bundle loge les invités d'un événement — une fin de semaine de jeu, une retraite, un congrès avec un bloc
d'hôtel. Le séjour d'un invité garde ses nuits, en dates sans heure, les besoins qu'il a déclarés dans une liste
fermée, les invités avec qui il partagerait une chambre et les chambres qu'il préfère ; rien d'autre, et seulement les
besoins que l'organisateur a choisi de demander. Les chambres et leurs lits viennent de l'application, qui les garde
comme ses ressources de réservation ou dans sa configuration.

Chaque lit est une ressource de `phil/reservation` : un invité reçoit un lit libre chacune de ses nuits, de sorte que
deux invités se suivent dans le même lit à des nuits différentes, et un lit double n'est partagé que par des invités
qui se sont demandés l'un l'autre. Un plan donne un lit à chaque invité qui n'en a pas encore avec `phil/assignment` :
les invités qui se sont demandés partagent une chambre, chaque chambre est choisie parmi celles qui répondent aux
besoins, les préférées d'abord, et les invités qui ne peuvent pas grimper reçoivent les lits du bas. Un hôtel reprend,
dès la date de libération de son bloc, les chambres où personne ne dort.

Ce que l'hébergement garde est personnel, et une partie est sensible. Les hôtes et l'hôtel voient une liste
d'hébergement réduite — chambre, lit, invité, nuits — et le responsable de l'hébergement voit les besoins auxquels
chaque chambre doit répondre, jamais leur raison, ni qui a demandé qui. Les séjours et les lits d'un événement sont
purgés un nombre fixe de jours après son dernier jour, par commande ou selon un horaire, et phil/privacy-bundle exporte
et efface ceux d'un invité sur demande.

Aucun service ne garde d'état entre les requêtes, et chacun tourne dans un worker.

## État

| Partie | État |
|---|---|
| `PhilLodgingBundle` et sa configuration `phil_lodging` | Implémenté et testé |
| Les séjours : nuits sans heure, besoins d'une liste fermée, colocataires et chambres préférées, la politique de saisie | Implémenté et testé |
| Les chambres, les lits comme ressources de réservation, un lit donné à la main avec chaque raison de refus | Implémenté et testé |
| Le plan par `phil/assignment` : colocataires mutuels ensemble, besoins respectés, préférences suivies, lits du bas gardés | Implémenté et testé |
| Les blocs de chambres rendus à l'hôtel dès leur date de libération | Implémenté et testé |
| La liste d'hébergement réduite et la liste du responsable | Implémenté et testé |
| La purge après chaque événement, par message, horaire et la commande `phil:lodging:purge` | Implémenté et testé |
| Le stockage Doctrine DBAL, ses tables dans le schéma de l'ORM, sur SQLite, MySQL 8.4 et PostgreSQL 17 | Implémenté et testé |
| L'export et l'effacement des séjours et des lits d'un invité par phil/privacy-bundle | Implémenté et testé |
| Formulaires, pages Twig et un inventaire lu dans phil/reservation-bundle | Prévu |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation, les tables, l'inventaire des chambres. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Séjours](doc/fr/stays.md) | Ce que garde un séjour, la politique de saisie, les nuits sans heure. |
| [Lits](doc/fr/beds.md) | Chambres et lits, un lit donné à la main, le plan, les blocs de chambres. |
| [Vie privée](doc/fr/privacy.md) | Les deux vues, la purge après l'événement, l'export et l'effacement. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, le message, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et comment tester du code qui utilise `Lodging`. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```sh
composer require phil/lodging-bundle
```

```php
// config/bundles.php
Phil\LodgingBundle\PhilLodgingBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_lodging.yaml
phil_lodging:
    inventory: App\Lodging\CampRooms   # a service implementing RoomInventory
    needs: [no_upper_bunk, step_free]
    purge:
        schedule: true
```

```php
use Phil\Assignment\Seed;
use Phil\LodgingBundle\Application\Lodging;
use Phil\LodgingBundle\Domain\LodgingNeed;
use Phil\LodgingBundle\Domain\ValueObject\Stay;
use Phil\LodgingBundle\Domain\ValueObject\StayDates;

$lodging->open('summer-weekend', endsOn: '2027-06-13');
$lodging->register(new Stay(
    'summer-weekend',
    'u-104',
    StayDates::of('2027-06-11', '2027-06-13'),
    needs: [LodgingNeed::NoUpperBunk],
    roommates: ['u-201'],
));

$plan = $lodging->plan('summer-weekend', Seed::random());   // keep $plan->seed to run it again
$lodging->roomingList('summer-weekend');                     // room, bed, guest, nights: for hosts and the hotel
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-mbstring`, Symfony 8.2 ou une version plus récente et Doctrine DBAL 4.6
ou une version plus récente.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
