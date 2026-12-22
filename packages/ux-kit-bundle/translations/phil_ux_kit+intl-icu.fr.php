<?php

declare(strict_types=1);

/*
 * Les mots des recettes, dans le domaine phil_ux_kit : l'application en remplace n'importe lequel dans son catalogue.
 */
return [
    // Time : un moment et le fuseau dans lequel il est écrit.
    'time.zone' => '{time} ({zone})',
    // Time avec isLocal : le moment réécrit dans le fuseau du navigateur.
    'time.local' => '{time} (votre heure, {zone})',
    // Pagination : le nom de la navigation, puis ce qui est lu à la place de ses points de suspension.
    'pagination.label' => 'Pagination',
    'pagination.more' => 'Autres pages',
    // Pagination : les liens vers les pages voisines ; chaque _label, lu par les lecteurs d'écran, contient les mots affichés.
    'pagination.previous' => 'Précédente',
    'pagination.previous_label' => 'Page précédente',
    'pagination.next' => 'Suivante',
    'pagination.next_label' => 'Page suivante',
];
