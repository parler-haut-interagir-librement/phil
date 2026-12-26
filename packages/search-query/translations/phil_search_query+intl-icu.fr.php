<?php

declare(strict_types=1);

/*
 * The messages of the problems in French, in ICU MessageFormat, by kind of problem.
 */
return [
    'unreadable' => 'Cette recherche n’a pas pu être lue.',
    'too-long' => 'Cette recherche est trop longue : seuls ses {limit} premiers caractères sont lus.',
    'too-many-clauses' => 'Une recherche a au plus {limit} mots et filtres : le reste est ignoré.',
    'value-too-long' => 'Un mot ou une valeur a au plus {limit} caractères : le vôtre est ignoré.',
    'too-many-values' => 'Le nombre de valeurs de « {field} » est limité à {limit} : les autres sont ignorées.',
    'unclosed-quote' => 'Ce guillemet n’est jamais fermé.',
    'unclosed-bracket' => 'Ce crochet n’est jamais fermé.',
    'misspelled-field' => '« {text} » n’est pas un filtre : vouliez-vous dire « {suggestion} »?',
    'missing-value' => 'Le filtre « {field} » n’a pas de valeur. Écrivez-la juste après le deux-points, sans espace.',
    'not-a-choice' => '« {text} » n’est pas une valeur de « {field} ». Choisissez parmi : {choices}.',
    'not-a-flag' => 'Le filtre « {field} » est « oui » ou « non ».',
    'not-a-number' => '« {text} » n’est pas un nombre. Écrivez 5, >=5 ou 5..10.',
    'not-a-date' => '« {text} » n’est pas une date. Écrivez 2026-12-24, 2026-12, >=2026 ou 2026-01..2026-06.',
    'not-a-path' => '« {text} » n’est pas un emplacement. Écrivez ses parties séparées par « / ».',
    'reversed-range' => 'L’intervalle « {text} » finit avant de commencer.',
    'repeated-option' => '« {field} » est donné deux fois : le premier est gardé.',
    'excluded-option' => '« {field} » ne peut pas être exclu.',
    'invalid-label' => '« {text} » n’est pas une étiquette. Écrivez [nom], [nom=valeur] ou [nom>5].',
];
