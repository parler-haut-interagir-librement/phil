<!-- phil-dev source-sha256=8571d07cf70a863d51af483d394c162649c03ac5042571465b3382e3cb7c03af -->
# Logistique d'événement

Les tâches d'un événement portent sur ses parties : une séance du programme, une salle, une pièce d'équipement louée,
un fournisseur, un bénévole. Une tâche se lie à chacune par un type et un identifiant que l'application choisit, avec
le titre qu'elle avait. Le bundle ne les lit jamais : l'application garde ses séances, ses salles et ses fournisseurs,
et le bundle garde ce qu'il y a à faire à leur sujet.

## Les types

```yaml
phil_tasks:
    target_types: [session, room, equipment, supplier, volunteer]
```

Avec `target_types`, un lien vers tout autre type est refusé. Sans lui, chaque type peut être lié.

## Un tableau de l'événement

```php
$board = $boards->create($leadId, 'event-2027', 'Convention 2027 logistics', 'America/Toronto', [
    ['name' => 'To book'],
    ['name' => 'Waiting for an answer', 'wip' => 10],
    ['name' => 'Confirmed', 'done' => true],
]);

$hall = new Target('room', 'main-hall');
$projectors = new Target('equipment', 'projector-rental');
$caterer = new Target('supplier', 'caterer-42');

$book = $tasks->create($leadId, $board->id(), 'Book the main hall for Saturday', dueAt: new DateTimeImmutable('2027-01-15 17:00'));
$details->link($leadId, $book->id(), $hall, 'Main hall');

$rent = $tasks->create($leadId, $board->id(), 'Rent two projectors');
$details->link($leadId, $rent->id(), $projectors, 'Projector rental');
$details->link($leadId, $rent->id(), $hall, 'Main hall');

$lunch = $tasks->create($leadId, $board->id(), 'Order the Saturday lunch');
$details->link($leadId, $lunch->id(), $caterer, 'Le Bon Traiteur');
$details->addItem($leadId, $lunch->id(), 'Count the vegetarian meals');
$details->addItem($leadId, $lunch->id(), 'Pay the deposit');
```

## Tout ce qui touche une salle

La page d'une salle liste ce qu'il reste à faire à son sujet :

```php
$tasksOfTheHall = $views->linkedTo($memberId, $hall);
```

Une page contient au plus le nombre demandé, parmi les tâches que le membre voit ; la page suivante commence après le
dernier identifiant lu.

## Une séance déplacée, un fournisseur abandonné

Quand l'application renomme une séance ou une salle, elle le dit au bundle, et les liens prennent le nouveau titre :

```php
$maintenance->targetRelabelled(new Target('session', '17'), 'Opening keynote — Room B');
```

Quand elle retire un fournisseur, les liens restent et le disent, pour que personne ne perde la trace des tâches qui le
nommaient :

```php
$maintenance->targetRemoved($caterer);
// $link->isRemoved() is true for every task linked to the caterer
```

## Les corvées partagées

L'installation de la salle est l'affaire de tous : confiez-la aux bénévoles du matin. Chacun finit sa part, et la tâche
est faite quand le dernier a fini.

```php
$setup = $tasks->create($leadId, $board->id(), 'Set up the chairs of the main hall');
foreach (['volunteer-3', 'volunteer-8', 'volunteer-11'] as $volunteer) {
    $tasks->assign($leadId, $setup->id(), $volunteer);
}
```

Les coûts, les quantités et les contrats des fournisseurs ne sont pas des tâches : l'application les garde sur ses
propres cibles.
