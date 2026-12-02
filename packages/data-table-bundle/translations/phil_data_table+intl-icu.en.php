<?php

declare(strict_types=1);

/*
 * The labels of the domain `phil_data_table` that follow a count, in English, in ICU MessageFormat: `{count}` chooses
 * the plural form and `#` prints it in the number format of the locale.
 */
return [
    'table.results' => '{count, plural, =0 {No results.} one {# result.} other {# results.}}',
    'table.confirm.question' => '{count, plural, =1 {{action}: go ahead with this row?} one {{action}: go ahead with # row?} other {{action}: go ahead with these # rows?}}',
    'table.pagination.range' => '{count, plural, =0 {No rows} one {Row {first} of #} other {Rows {first} to {last} of #}}',
];
