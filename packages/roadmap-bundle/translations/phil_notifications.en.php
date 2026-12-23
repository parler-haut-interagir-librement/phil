<?php

declare(strict_types=1);

/*
 * The notifications of the roadmap, in the domain of phil/notifications-bundle: each template receives %subject%, the
 * item, and the data of the notification, %idea% when an idea is linked. What a move says is in the ICU file beside it.
 */
return [
    'phil_roadmap.idea_linked.title' => 'Your idea is on the roadmap: %subject%',
    'phil_roadmap.idea_linked.body' => 'Its supports now count for this item.',
    'phil_roadmap.item_moved.title' => 'On the roadmap: %subject%',
    'phil_roadmap.item_shipped.title' => 'Shipped: %subject%',
    'phil_roadmap.item_shipped.body' => 'What your idea asked for is out.',
    'phil_roadmap.item_dropped.title' => 'Dropped: %subject%',
    'phil_roadmap.item_dropped.body' => 'The item behind your idea was dropped; its page says why.',
];
