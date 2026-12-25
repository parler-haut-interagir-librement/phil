<!-- phil-dev source-sha256=647a438b04200239b4aaf53a52bc8609fac2c2c4b4513c01f389433a554f7e33 -->
# phil/tasks-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/tasks-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/tasks-bundle)

**Menez le travail d'une équipe sur des tableaux kanban dans Symfony : limites de travail en cours, tâches partagées
faites quand chaque responsable l'est, listes de vérification, répétitions, liens vers tout.**

phil/tasks-bundle donne à une application Symfony les tableaux d'une équipe qui fait avancer les choses ensemble : les
organisateurs d'un événement, les bénévoles d'un club, la rédaction d'un magazine. Un tableau a ses colonnes dans
l'ordre — à faire, en cours, fait, ou toutes autres —, chacune avec une limite de travail en cours qui l'empêche de
déborder, et certaines faites. Une tâche passe d'une colonne à l'autre, porte son échéance, sa description et sa liste
de sous-tâches, et est confiée aux membres qui la feront. Une tâche partagée entre plusieurs responsables est faite une
fois que chacun a fini sa part, et chaque part est un événement à elle. Une tâche peut se répéter selon une règle
iCalendar — chaque lundi, le premier de chaque mois — et sa prochaine occurrence apparaît une fois qu'elle est faite.

Une tâche peut être liée à tout ce que l'application nomme par un type et un identifiant : une séance d'un programme,
une salle, une pièce d'équipement, un fournisseur, un membre. Le bundle ne lit jamais ces cibles ; il liste les tâches
de l'une d'elles — tout ce qu'il reste à faire pour une salle — et garde un lien dont la cible a été retirée, en le
disant. Les mêmes tâches se voient en tableau, en calendrier de leurs échéances, en liste des tâches d'un membre à
travers les tableaux, ou en tâches d'une cible.

Il sert à toute application Symfony dont les équipes partagent du travail : la logistique d'un événement, les corvées
d'un club, une chaîne éditoriale. L'application dit qui fait partie d'une équipe et qui la gère, par une seule
politique ; les membres sont des identifiants stables, jamais des adresses courriel. Le bundle garde ses tables dans
Doctrine DBAL, vérifie chaque valeur là où elle entre, borne chaque liste, écrit chaque changement sous condition de la
révision lue pour que deux membres n'écrasent jamais le travail l'un de l'autre, et envoie des événements qui ne
portent que des identifiants.

## État

| Partie | État |
|---|---|
| `Boards` : créer avec des colonnes, renommer, ajouter, renommer, limiter, déplacer et retirer une colonne, archiver | Implémenté et testé |
| `Tasks` : créer, modifier, planifier, répéter, déplacer sous les limites, confier, finir une part, terminer, rouvrir, retirer | Implémenté et testé |
| `TaskDetails` : liens vers des cibles de l'application, liste de vérification | Implémenté et testé |
| `TaskViews` : tableau, calendrier, tâches d'un membre, tâches d'une cible | Implémenté et testé |
| `TaskMaintenance` : cibles retirées ou renommées, export et effacement d'un membre, joints aux demandes de `phil/privacy-bundle` par `TasksPrivacy` | Implémenté et testé |
| `DbalTaskRepository`, `InMemoryTaskRepository`, les tables ajoutées au schéma de l'ORM | Implémenté et testé, sur SQLite |
| Gabarits Twig de la trousse UX, glisser-déposer, contrôleurs d'exemple | Pas encore dans le bundle : l'application écrit ses pages |
| Export iCalendar des échéances, suivi du temps, diagrammes de Gantt | Pas encore dans le bundle |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, activation du bundle, les tables. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Tableaux et tâches](doc/fr/boards-and-tasks.md) | Colonnes et limites, déplacements, responsables et tâches partagées, répétitions, listes de vérification, vues. |
| [Logistique d'événement](doc/fr/event-logistics.md) | Des tâches liées aux séances, salles, équipements et fournisseurs d'un événement. |
| [Points d'extension](doc/fr/extension-points.md) | La politique, les événements, et ce que l'application remplace. |
| [Tests](doc/fr/testing.md) | Les tests du bundle et son banc d'essai. |
| [Référence](doc/fr/reference.md) | Chaque classe et service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\TasksBundle\PhilTasksBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_tasks.yaml
phil_tasks:
    policy: App\Tasks\TeamPolicy
```

```php
$board = $boards->create($managerId, 'event-2027', 'Convention 2027', 'America/Toronto');
$task = $tasks->create($memberId, $board->id(), 'Book the main hall', dueAt: new DateTimeImmutable('2027-01-15 17:00'));
$tasks->assign($memberId, $task->id(), $otherMemberId);
$tasks->move($memberId, $task->id(), $board->columns()[1]->id, 0); // to the top of "In progress"
$view = $views->board($memberId, $board->id());                     // the columns and their tasks
```

## Prérequis

PHP 8.5 ou une version plus récente, Symfony 8.2 ou une version plus récente, Doctrine DBAL 4.6 ou une version plus
récente et phil/recurrence.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
