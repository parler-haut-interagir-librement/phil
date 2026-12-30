<!-- phil-dev source-sha256=7ff27445a4b799414be69db638bf0344e4e82501d155ad213fde53cfe3d2edd6 -->
# phil/convention-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/convention-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/convention-bundle)

**Une programmation de convention sur le bundle de calendrier : les salles et leurs tables, les créneaux, les séances
avec leurs places par table, les inscriptions des joueurs et des meneurs, les listes d'attente, et les conflits de
salles et de personnes.**

phil/convention-bundle est un bundle Symfony pour la programmation d'une convention de jeux, d'un festival ou d'une
journée de jeux.

Une **salle** compte tant de **tables** et peut se trouver à un lieu de `phil/calendar-bundle`. Un **créneau** est une
plage de temps : *samedi matin*, de 9 h à 13 h. Une **séance** est un jeu mené dans un créneau, dans une salle, à une
table ou plus du même nombre de places : une table joue à partir de son minimum de joueurs et en prend jusqu'à son
maximum.

On s'**inscrit** pour jouer ou pour mener une table. Un joueur qui ne demande aucune table est placé à celle qui a le
moins de joueurs, pour que les tables atteignent leur minimum ensemble ; une séance pleine le met sur sa **liste
d'attente**, servie dans l'ordre des inscriptions quand une place se libère. Un meneur prend la table demandée, ou la
première qui n'en a pas, et aucune place.

Les tables d'une salle et chaque personne sont des ressources de `phil/reservation` : une séance qui demande plus de
tables que la salle n'en a de libres dans son créneau — celles des créneaux qui le chevauchent comptées — est refusée,
tout comme une inscription qui placerait quelqu'un deux fois en même temps. Le refus nomme les séances en cause.

Chaque séance peut être **publiée** au calendrier comme événement de son créneau, au lieu de sa salle, avec autant de
places que ses tables en ont : les vues du calendrier, ses flux iCalendar et les calendriers personnels la montrent
alors.

Une séance peut avoir un **prix** : avec `phil/commerce-bundle`, ses places sont vendues, l'acheteur est inscrit une
fois la commande payée, et un remboursement libère la place. Une programmation de **Tabletop.Events** s'importe sans
écraser ce que les organisateurs ont changé, et toute la programmation s'exporte en horaire **frab**, que lisent les
applis d'horaire, les horaires de bénévoles et l'affichage. Un meneur qui se retire laisse la table ouverte, et
l'application prévient ses joueurs.

## État

| Partie | État |
|---|---|
| `PhilConventionBundle` et sa configuration `phil_convention` | Implémenté et testé |
| Salles et tables, créneaux, séances avec leurs places par table et une langue | Implémenté et testé |
| Inscriptions pour jouer ou pour mener, table demandée, listes d'attente, places libérées et données dans l'ordre | Implémenté et testé |
| Conflits de salles et de personnes, trouvés par `phil/reservation` | Implémenté et testé |
| Inscriptions et programmation sous des verrous de `symfony/lock`, pour que deux personnes ne prennent jamais la dernière place | Implémenté et testé |
| La programmation dans Doctrine DBAL (cinq tables, ajoutées au schéma de l'ORM) ou en mémoire | Implémenté et testé |
| Séances publiées dans `phil/calendar-bundle`, mises à jour, dépubliées, marquées annulées | Implémenté et testé |
| Séances payantes : places vendues par `phil/commerce-bundle`, acheteurs inscrits, places libérées au remboursement, places libérées signalées | Implémenté et testé |
| Un meneur qui se retire : la table gardée, ses joueurs prévenus | Implémenté et testé |
| Programmations importées de Tabletop.Events et fusionnées sans rien écraser | Implémenté et testé |
| L'export frab, `schedule.xml` et sa forme JSON | Implémenté et testé |
| L'importateur Warhorn (privé, une fois l'accord de Warhorn obtenu), brouillons de programmation versionnés, formulaires et pages | Pas écrit |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation, les tables. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [La programmation](doc/fr/programme.md) | Salles, créneaux, séances, inscriptions, listes d'attente, conflits, calendrier, séances payantes, imports et export frab. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests du bundle. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |
| [Mise à niveau](UPGRADE.fr.md) | Ce qui change d'une version mineure à la suivante, et quoi faire. |

## Démarrage rapide

```php
// config/bundles.php
Phil\CalendarBundle\PhilCalendarBundle::class => ['all' => true],
Phil\ConventionBundle\PhilConventionBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_convention.yaml
phil_convention:
    calendar:
        tags: ['Convention']
```

```php
$hall = $programme->addRoom('Main hall', 12);
$morning = $programme->addSlot('Saturday morning', new DateTimeImmutable('2027-05-01 09:00'), new DateTimeImmutable('2027-05-01 13:00'));
$session = $programme->schedule('Dungeon crawl', $morning->id, $hall->id, tables: 2, minSeats: 3, maxSeats: 5);

$programme->signUp($session->id, 'member:17', Role::GameMaster);
$programme->signUp($session->id, 'member:42');
$programmeCalendar->publish($session->id);
```

## Prérequis

PHP 8.5 ou plus récent, et Symfony 8.2 ou plus récent avec Doctrine DBAL 4, `phil/calendar-bundle` et
`phil/reservation`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
