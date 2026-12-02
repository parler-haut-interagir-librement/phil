<?php

declare(strict_types=1);

/*
 * The labels of the domain `phil_reviews` that follow a count, in French, in ICU MessageFormat: `{count}` chooses
 * the plural form and `#` prints it in the number format of the locale.
 */
return [
    'page.reviews' => '{count, plural, =0 {Aucun avis pour l’instant} =1 {Un avis} one {# avis} other {# avis}}',
    'summary.average' => '{count, plural, =1 {{average} sur {scale}, d’après un avis} one {{average} sur {scale}, d’après # avis} other {{average} sur {scale}, d’après # avis}}',
    'summary.too_few' => '{count, plural, =1 {Un avis pour l’instant : une moyenne s’affiche à partir de {minimum} avis.} one {# avis pour l’instant : une moyenne s’affiche à partir de {minimum} avis.} other {# avis pour l’instant : une moyenne s’affiche à partir de {minimum} avis.}}',
    'summary.criterion' => '{count, plural, =1 {{average} sur {scale}, une note} one {{average} sur {scale}, # note} other {{average} sur {scale}, # notes}}',
    'summary.times' => '{count, plural, =1 {une fois} one {# fois} other {# fois}}',
    'form.superlatives' => '{count, plural, =1 {Un superlatif, si vous le souhaitez} one {Jusqu’à # superlatif, si vous le souhaitez} other {Jusqu’à # superlatifs, si vous le souhaitez}}',
];
