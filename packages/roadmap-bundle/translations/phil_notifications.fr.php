<?php

declare(strict_types=1);

/*
 * The notifications of the roadmap, in the domain of phil/notifications-bundle: each template receives %subject%, the
 * item, and the data of the notification, %idea% when an idea is linked. What a move says is in the ICU file beside it.
 */
return [
    'phil_roadmap.idea_linked.title' => 'Votre idée est sur la feuille de route : %subject%',
    'phil_roadmap.idea_linked.body' => 'Ses appuis comptent maintenant pour cet élément.',
    'phil_roadmap.item_moved.title' => 'Sur la feuille de route : %subject%',
    'phil_roadmap.item_shipped.title' => 'Livré : %subject%',
    'phil_roadmap.item_shipped.body' => 'Ce que votre idée demandait est livré.',
    'phil_roadmap.item_dropped.title' => 'Abandonné : %subject%',
    'phil_roadmap.item_dropped.body' => 'L’élément derrière votre idée est abandonné ; sa page dit pourquoi.',
];
