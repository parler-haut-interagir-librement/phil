<?php

declare(strict_types=1);

/*
 * The labels of the domain `phil_data_table` that follow a count, in French, in ICU MessageFormat: `{count}` chooses
 * the plural form and `#` prints it in the number format of the locale.
 */
return [
    'table.results' => '{count, plural, =0 {Aucun résultat.} one {# résultat.} other {# résultats.}}',
    'table.confirm.question' => '{count, plural, =1 {{action} : poursuivre pour cette ligne ?} one {{action} : poursuivre pour # ligne ?} other {{action} : poursuivre pour ces # lignes ?}}',
    'table.pagination.range' => '{count, plural, =0 {Aucune ligne} one {Ligne {first} sur #} other {Lignes {first} à {last} sur #}}',
];
