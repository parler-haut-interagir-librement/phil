# Event logistics

The tasks of an event are about its parts: a session of the program, a room, a piece of equipment rented, a supplier,
a volunteer. A task links to each of them by a type and an identifier the application chooses, with the title it had.
The bundle never reads them: the application keeps its sessions, rooms and suppliers, and the bundle keeps what there
is to do about them.

## The types

```yaml
phil_tasks:
    target_types: [session, room, equipment, supplier, volunteer]
```

With `target_types`, a link to any other type is refused. Without it, every type is linked to.

## A board of the event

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

## Everything about one room

The page of a room lists what remains to do about it:

```php
$tasksOfTheHall = $views->linkedTo($memberId, $hall);
```

A page holds at most the number asked, among the tasks the member sees; the next page starts after the last identifier
read.

## A session moved, a supplier dropped

When the application renames a session or a room, it tells the bundle, and the links take the new title:

```php
$maintenance->targetRelabelled(new Target('session', '17'), 'Opening keynote — Room B');
```

When it removes a supplier, the links stay and say so, so that nobody loses track of the tasks that named it:

```php
$maintenance->targetRemoved($caterer);
// $link->isRemoved() is true for every task linked to the caterer
```

## Shared chores

The setting up of the hall is everyone's: assign it to the volunteers of the morning. Each finishes their share, and
the task is done when the last one has.

```php
$setup = $tasks->create($leadId, $board->id(), 'Set up the chairs of the main hall');
foreach (['volunteer-3', 'volunteer-8', 'volunteer-11'] as $volunteer) {
    $tasks->assign($leadId, $setup->id(), $volunteer);
}
```

Costs, quantities and suppliers' contracts are not tasks: the application keeps them on its own targets.
