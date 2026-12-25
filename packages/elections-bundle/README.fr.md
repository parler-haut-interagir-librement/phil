<!-- phil-dev source-sha256=c426cc125acad822cc1eec63d044396ba365f4b01d8fb066243078bf2fe0a12e -->
# phil/elections-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/elections-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/elections-bundle)

**Élections de modérateurs par-dessus phil/poll-bundle : candidatures, questionnaire, primaire quand beaucoup se
présentent, scrutin dépouillé au vote unique transférable, dépouillement vérifié par des scrutateurs, journal des
décisions.**

phil/elections-bundle mène les élections qu'une communauté tient pour choisir ses modérateurs, ou tout petit conseil,
sur les bulletins de `phil/poll-bundle`. Une **élection** d'une **portée** — un forum, une équipe — pourvoit de un à
vingt **sièges**. Ses gestionnaires la préparent en brouillon, puis l'annoncent ; dès lors elle suit son
**calendrier** :

1. les **candidatures** s'ouvrent : les membres **se portent candidats**, sous le nom affiché sur le bulletin, avec une
   déclaration ;
2. les candidatures se ferment : les candidats répondent au **questionnaire**, jusqu'à dix questions que fixent les
   gestionnaires ;
3. quand le calendrier prévoit une **primaire** et que plus de candidats sont en lice que ses finalistes, les membres
   approuvent ceux qu'ils veulent au scrutin ; les finalistes les plus approuvés restent, avec tous ceux à égalité pour
   la dernière place ;
4. le **scrutin** s'ouvre : les électeurs classent les candidats, autant qu'ils le souhaitent ; le scrutin se ferme de
   lui-même ;
5. les **scrutateurs** voient le **dépouillement**, tour par tour, et le **publient** ; tout le monde voit alors le
   résultat.

Les candidats encore en lice à l'ouverture du scrutin deviennent les options d'un sondage de phil/poll-bundle,
dépouillé au vote unique transférable de Meek sur les sièges, en nombres exacts, chaque tour publié ; ils sont déclarés
dans un ordre **tiré au sort**, qui est l'ordre du bulletin et le dernier recours d'une égalité. S'il n'y a pas plus de
candidats que de sièges, ils sont **élus par acclamation**, sans scrutin. Les bulletins sont **anonymes** par défaut :
chacun est gardé à l'écart de son électeur et ne se modifie que par le reçu remis avec lui.

La **politique** de l'application dit qui gère, qui peut se porter candidat et qui peut voter — une réputation, une
ancienneté — et qui scrute ; quoi qu'elle dise, **un membre qui s'est porté candidat à une élection ne la gère ni ne la
scrute**, et le sondage d'une élection n'est géré que par l'élection, de sorte que personne ne le ferme, ne le supprime
ni n'en lit le dépouillement par le bundle de sondages. Chaque écriture est conditionnelle à l'élection lue : une
candidature qui court contre l'ouverture du scrutin y figure ou est refusée, et deux workers qui appliquent le
calendrier font avancer une élection une seule fois. Chaque décision — d'un gestionnaire, d'un scrutateur ou du
calendrier — s'écrit au **journal** de l'élection avec l'écriture qui la prend.

Chaque changement est diffusé comme un événement PSR-14 qui ne porte que des identifiants. Aucun service ne garde
d'état entre deux requêtes, et chacun s'exécute dans un worker.

## État

| Partie | État |
|---|---|
| `PhilElectionsBundle` et sa configuration `phil_elections` | Implémenté et testé |
| Élections créées en brouillon, révisées, reprogrammées, annoncées, annulées avec un motif, supprimées | Implémenté et testé |
| Le calendrier — candidatures, questionnaire, primaire, scrutin, dépouillement — appliqué par `ElectionCycle`, une seule fois même avec deux workers | Implémenté et testé |
| La commande `phil:elections:advance`, qui applique le calendrier | Implémenté et testé |
| Une primaire avant le scrutin quand plus de candidats sont en lice que ses finalistes, les égalités à la coupure retenues | Implémenté et testé |
| Le journal des décisions, les membres qui ont décidé montrés aux gestionnaires et aux scrutateurs | Implémenté et testé |
| Candidatures déposées, révisées, répondant au questionnaire, retirées, disqualifiées avec un motif public | Implémenté et testé |
| Le scrutin comme sondage de phil/poll-bundle, vote unique transférable sur les sièges, candidats dans un ordre tiré au sort | Implémenté et testé |
| Bulletins déposés, modifiés et retirés, anonymes avec un reçu ou nominatifs | Implémenté et testé |
| L'acclamation quand il n'y a pas plus de candidats que de sièges | Implémenté et testé |
| Le dépouillement vu par les scrutateurs une fois le scrutin fermé, publié avec chaque tour | Implémenté et testé |
| La politique de phil/poll-bundle décorée pour les sondages des élections | Implémenté et testé |
| Le stockage Doctrine DBAL, et un stockage en mémoire pour les tests | Implémenté et testé |
| L'export et l'oubli d'un membre, joints aux demandes de `phil/privacy-bundle` | Implémenté et testé |
| Gabarits Twig du kit PHIL UX et contrôleurs d'exemple | Non écrit : l'application rend les pages |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, les tables, l'application du calendrier. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Mener une élection](doc/fr/elections.md) | Les phases, les candidatures et le questionnaire, la primaire, le scrutin et le tirage au sort, le dépouillement et sa publication, l'acclamation, l'annulation, le journal, les écritures concurrentes, les événements, l'effacement. |
| [Points d'extension](doc/fr/extension-points.md) | La politique, le stockage, les événements, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et comment tester du code qui mène des élections. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```sh
composer require phil/elections-bundle
```

```php
// config/bundles.php
Phil\PollBundle\PhilPollBundle::class => ['all' => true],
Phil\ElectionsBundle\PhilElectionsBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_elections.yaml
phil_elections:
    managers: ['member-1']
    scrutineers: ['member-2', 'member-3']
```

```php
use Phil\ElectionsBundle\Domain\ValueObject\Schedule;

$election = $elections->create('member-1', 'forum', 'Moderators 2027', 2, Schedule::of(
    new DateTimeImmutable('2027-01-04 00:00 UTC'),
    new DateTimeImmutable('2027-01-11 00:00 UTC'),
    new DateTimeImmutable('2027-01-13 00:00 UTC'),
    new DateTimeImmutable('2027-01-18 00:00 UTC'),
), questions: ['Why do you stand?']);
$elections->announce('member-1', $election->id());

// bin/console phil:elections:advance, from a schedule of the application every minute or few, which calls:
$cycle->run();

$candidacy = $candidacies->stand('member-7', $election->id(), 'Ann', 'Five years on the help forum.');
$receipt = $ballots->vote('member-9', $election->id(), [$candidacy->id(), $other->id()])->receipt;

$count = $pages->count($election->id(), 'member-2');
$elections->publish('member-2', $election->id());
$elected = $pages->elected($election->id());
```

## Prérequis

PHP 8.5 ou une version plus récente avec mbstring et sodium, Symfony 8.2 ou plus récent, Doctrine DBAL 4.6 ou plus
récent et phil/poll-bundle.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt PHIL : lisez le [guide de contribution](CONTRIBUTING.fr.md) et
le [code de conduite](CODE_OF_CONDUCT.fr.md). Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.fr.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, faisant affaire sous le nom Le Gnome Archiviste ; un projet Parler Haut Interagir Librement.
Voir [LICENSE](LICENSE).
