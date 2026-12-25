<!-- phil-dev source-sha256=b5b4d20ecd54abc26f6e87c2d0ca36c32ff4ca4fdd920e6e5b31c99d7e927bef -->
# Tableaux et tâches

## Les tableaux et leurs colonnes

Un tableau appartient à une équipe, que l'application nomme : `event-2027`, `club-42`. Seuls ceux qui gèrent l'équipe
créent ses tableaux et changent leurs colonnes ; ceux qui en font partie voient les tableaux et travaillent à leurs
tâches. Un tableau d'une équipe dont le membre ne fait pas partie répond comme un tableau inconnu.

```php
$board = $boards->create($managerId, 'event-2027', 'Convention 2027', 'America/Toronto', [
    ['name' => 'Backlog'],
    ['name' => 'This week', 'wip' => 8],
    ['name' => 'Doing', 'wip' => 3],
    ['name' => 'Done', 'done' => true],
]);
```

Sans colonnes, un tableau reçoit « To do », « In progress » et « Done ». Les noms sont à traduire par l'application.
Un tableau a de 1 à 20 colonnes, aux noms uniques quelle que soit leur casse, et garde toujours une colonne qui n'est
pas faite : la première d'entre elles est celle où le travail commence. Qu'une colonne soit faite se décide quand elle
est ajoutée.

`addColumn()`, `renameColumn()`, `limitColumn()`, `moveColumn()` et `removeColumn()` changent les colonnes ; une
colonne n'est retirée qu'une fois vide. `archive()` sort un tableau de la liste de l'équipe sans toucher à ses tâches ;
un tableau archivé ne prend aucune nouvelle tâche, et `unarchive()` le ramène.

## Les limites de travail en cours

Une colonne qui n'est pas faite peut contenir au plus tant de tâches, de 1 à 999. Une tâche créée dans une colonne à sa
limite, ou déplacée vers elle, est refusée avec `LimitReached`, et rien ne change. Une limite fixée sous le nombre de
tâches qu'une colonne contient déjà est gardée : aucune tâche n'entre tant qu'assez ne sont pas sorties. Une colonne
faite n'a pas de limite : le travail fini n'attend jamais de place. `BoardView::isFull()` dit à la page quelles
colonnes n'en prennent plus.

## Les tâches et leurs places

```php
$task = $tasks->create($memberId, $boardId, 'Book the main hall', description: 'Two quotes at least', dueAt: $due);
$tasks->move($memberId, $task->id(), $doingColumnId, 0);
```

Une tâche est créée au bas d'une colonne, la première colonne ouverte du tableau par défaut. `move()` la met à une
place, à partir de 0 en haut, dans toute colonne de son tableau, au bas quand la place dépasse la fin ; les tâches des
deux colonnes sont renumérotées pour que leurs places se suivent. `edit()`, `schedule()` et `remove()` changent le
reste.

## Faites, partagées et rouvertes

Une tâche est faite de trois façons : `complete()`, un déplacement vers une colonne faite, ou le dernier responsable
qui finit sa part. Une tâche terminée dans une colonne ouverte va au bas de la première colonne faite du tableau. Une
tâche terminée qui passe d'une colonne faite à une ouverte est rouverte, et `reopen()` envoie une tâche d'une colonne
faite au bas de la première colonne ouverte du tableau.

```php
$tasks->assign($memberId, $taskId, 'member-7');
$tasks->assign($memberId, $taskId, 'member-9');
$tasks->finish('member-7', $taskId);  // AssigneeFinished: the task is still open
$tasks->finish('member-9', $taskId);  // AssigneeFinished, then TaskCompleted
```

Une tâche a au plus 20 responsables, chacun membre de l'équipe du tableau. Chacun finit sa propre part, avec un
événement à lui, pour que l'application puisse remercier chacun. Retirer le seul responsable qui n'avait pas fini
termine la tâche. Une tâche rouverte n'a aucun responsable qui a fini.

## Les répétitions

```php
$tasks->schedule($memberId, $taskId, new DateTimeImmutable('2027-01-04 09:00', new DateTimeZone('America/Toronto')));
$tasks->repeat($memberId, $taskId, 'FREQ=WEEKLY;BYDAY=MO');
```

Une tâche qui a une échéance se répète selon une règle RFC 5545, lue par phil/recurrence : chaque jour, chaque
semaine, chaque mois ou chaque année, par jour de la semaine, par jour du mois, jusqu'à une date ou tant de fois. La
règle compte depuis l'échéance où elle a été fixée, à l'heure locale du tableau : une tâche hebdomadaire à 9 h à
Toronto reste à 9 h à travers les changements d'heure.

Quand une tâche qui se répète est faite, sa prochaine occurrence est créée au bas de la première colonne ouverte du
tableau, même quand cette colonne est à sa limite : même titre, description, règle, responsables, liens et liste de
vérification, personne qui a fini, rien de coché, échéance à la prochaine occurrence après son échéance et après le
moment où elle a été faite, pour que les occurrences manquées pendant le retard soient sautées. La tâche faite cesse de
se répéter : la rouvrir ne crée pas de seconde série. Une fois la règle terminée, aucune occurrence ne suit. Un tableau
à sa borne de tâches refuse la fin avec `LimitReached`.

## Listes de vérification et liens

```php
$details->addItem($memberId, $taskId, 'Call the caterer');
$details->checkItem($memberId, $taskId, 0);
$details->link($memberId, $taskId, new Target('room', 'main-hall'), 'Main hall');
```

Une liste de vérification contient 50 éléments, chacun coché avec son moment, selon sa place à partir de 0. Une tâche
se lie à 20 cibles de l'application, chacune un type et un identifiant, avec le titre qu'elle avait ;
[Logistique d'événement](event-logistics.md) montre à quoi elles servent.

## Les vues

| Vue | Appel | Ce qu'elle répond |
|---|---|---|
| Tableau | `TaskViews::board()` | Les colonnes dans l'ordre, chacune avec ses tâches à partir du haut, et si elle est pleine. |
| Calendrier | `TaskViews::calendar()` | Les tâches d'un tableau dues d'un moment à un autre, la plus proche d'abord. |
| Tâches d'un membre | `TaskViews::assignedTo()` | Les tâches ouvertes ou faites confiées au membre, les échues d'abord, sur les tableaux de ses équipes. |
| Tâches d'une cible | `TaskViews::linkedTo()` | Les tâches liées à une cible que le membre voit, par identifiant, une page après l'autre. |

Chaque liste rend de 1 à 200 lignes.

## Deux membres à la fois

Chaque changement lit le tableau ou la tâche, le change et l'écrit sous condition de la révision lue. Quand le
changement d'un autre membre est passé avant, l'écriture lance `ConcurrentChange` et rien n'est écrit : relisez et
réessayez. Les changements qui touchent les places des tâches d'un tableau — créer, déplacer, terminer, rouvrir,
retirer — écrivent d'abord le tableau dans la même transaction, pour que deux d'entre eux ne s'entremêlent jamais et
qu'une limite ne soit jamais dépassée par deux déplacements à la fois.

## L'export et l'effacement

`TaskMaintenance::export($member)` donne les tableaux qu'un membre a créés et les tâches qu'il a créées ou qui lui sont
confiées ; `forget($member)` le retire de chaque tâche et de chaque tableau, qui restent à leur équipe, sans créateur.

Quand phil/privacy-bundle est installé, `TasksPrivacy` fait les deux dans les demandes d'accès et d'effacement d'une
personne, comme module `tasks`, sans rien configurer. Son export ne nomme aucun autre assigné. Ce que quelqu'un a écrit
d'une personne dans un titre, une description ou une liste à cocher est un texte de l'équipe : c'est elle qui le
corrige.
