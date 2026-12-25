<!-- phil-dev source-sha256=c8a9145039cb349bb1a875c4617f2f57aa877edfd3f2b5d9e04332c068ad13a1 -->
# phil/groups-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/groups-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/groups-bundle)

**Animez des clubs et des équipes dans Symfony : des groupes avec visibilités, règles d'adhésion et rôles, des
rencontres récurrentes, des présences vues par les organisateurs, des modules par groupe.**

phil/groups-bundle est un bundle Symfony pour les groupes de membres — un club d'échecs, une table de jeu, une équipe
d'étude. Chaque groupe a une page, ses membres et leurs rôles, ses rencontres, et les modules qu'il choisit dans le
registre des espaces de l'application.

- **Quatre visibilités** : un groupe public montre tout à tout le monde ; un groupe non répertorié fait de même pour
  qui en a l'adresse et reste hors du répertoire ; un groupe privé montre sa fiche à tout le monde et son contenu à ses
  membres ; un groupe secret reste introuvable pour qui n'est ni membre ni invité.
- **Trois façons d'adhérer** : tout de suite, sur une demande qu'un organisateur approuve, ou sur invitation
  seulement. Inviter une personne qui a fait une demande approuve la demande.
- **Des rôles qui gardent le groupe en vie** : organisateurs, coorganisateurs et membres. Les organisateurs et les
  coorganisateurs gèrent les membres ; seul un organisateur révise ou supprime le groupe et donne des rôles. Le dernier
  organisateur ne part pas, n'est pas retiré et ne se démet pas : un autre membre devient d'abord organisateur.
- **Une création derrière un niveau de confiance** : par défaut, un membre crée un groupe dès que l'échelle de
  confiance de `phil/trust-levels` ouvre le privilège `create_group` ; une application ouvre la création à tout le
  monde ou écrit sa propre politique.
- **Des modules par `phil/spaces`** : chaque groupe est un espace du genre `group`. Les nouveaux groupes activent les
  modules configurés ; les permissions d'un membre viennent des rôles que l'espace lui donne, de sorte qu'un groupe
  peut confier les présences à ses coorganisateurs.
- **Des rencontres récurrentes** : une règle RFC 5545 de `phil/recurrence`, gardée à l'heure locale d'un fuseau horaire
  nommé, de sorte qu'une rencontre hebdomadaire à 19 h 00 reste à 19 h 00 au changement d'heure. Les occurrences sont
  lues par quiconque voit le contenu du groupe, avec des bornes sur chaque liste.
- **Des présences pour les organisateurs seulement** : consignées une fois l'occurrence commencée, pour les membres
  actifs, et lues seulement avec la permission `meetings.attendance`, que les organisateurs détiennent par défaut.
- **Oublier une personne** : `forgetMember()` retire chaque adhésion et chaque ligne de présence d'une personne et
  nomme les groupes restés sans organisateur ; `phil/privacy-bundle` le joint, avec un export, aux demandes d'une
  personne.
- **Des événements qui ne portent que des identifiants**, PSR-14, et des services qui ne gardent rien entre les
  requêtes.

## État

| Partie | État |
|---|---|
| Groupes, visibilités, façons d'adhérer, slugs | Implémenté et testé |
| Adhésions : adhérer, demander, inviter, approuver, quitter, retirer, rôles, dernier organisateur | Implémenté et testé |
| Politiques de création : niveau de confiance, ouverte, celle de l'application | Implémenté et testé |
| Modules et permissions par le registre des espaces, le module `meetings` | Implémenté et testé |
| Rencontres uniques ou récurrentes, occurrences, présences | Implémenté et testé |
| Les modèles de lecture de la page et du répertoire | Implémenté et testé |
| Dépôts Doctrine et en mémoire, événements PSR-14 | Implémenté et testé |
| Gabarits Twig de la page et du répertoire, en anglais et en français | Implémenté et testé |
| Pages et routes : annuaire, page, formulaires de création et de modification, adhésion, départ, approbation | Implémenté et testé |
| Adhésion par règle, listes d'attente des rencontres | Pas écrit |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, les services dont le bundle a besoin. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Groupes](doc/fr/groups.md) | Visibilités, façons d'adhérer, rôles, adhésions, oublier une personne, la page et le répertoire. |
| [Rencontres](doc/fr/meetings.md) | Planification, occurrences, fuseaux horaires, présences et leurs permissions. |
| [Pages](doc/fr/pages.md) | Les routes, qui voit et fait quoi, les réponses, le formulaire et ses règles. |
| [Gabarits](doc/fr/templates.md) | Les gabarits Twig de la page et du répertoire, leurs variables et leurs blocs. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les événements, le module à enregistrer. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et comment tester le code qui utilise des groupes. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\GroupsBundle\PhilGroupsBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_groups.yaml
phil_groups:
    default_modules: [meetings]
```

```php
use Phil\GroupsBundle\Application\Groups;
use Phil\GroupsBundle\Application\Meetings;
use Phil\GroupsBundle\Domain\Enum\JoinPolicy;
use Phil\GroupsBundle\Domain\Enum\Visibility;

$group = $groups->create('member-17', 'chess-club', 'Chess club', 'Tuesday evenings.', Visibility::Private, JoinPolicy::Request);
$groups->join($group->id(), 'member-42');                 // a request
$groups->approve($group->id(), 'member-17', 'member-42'); // now a member

$meeting = $meetings->schedule(
    $group->id(),
    'member-17',
    'Weekly game',
    new DateTimeImmutable('2026-12-08 19:00', new DateTimeZone('America/Toronto')),
    'FREQ=WEEKLY;BYDAY=TU',
);
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-mbstring`, Symfony 8.2 ou une version plus récente, et Doctrine ORM 3.8
ou une version plus récente pour le dépôt Doctrine.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
