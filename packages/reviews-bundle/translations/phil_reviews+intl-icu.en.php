<?php

declare(strict_types=1);

/*
 * The labels of the domain `phil_reviews` that follow a count, in English, in ICU MessageFormat: `{count}` chooses
 * the plural form and `#` prints it in the number format of the locale.
 */
return [
    'page.reviews' => '{count, plural, =0 {No review yet} =1 {One review} other {# reviews}}',
    'summary.average' => '{count, plural, =1 {{average} out of {scale}, from one review} other {{average} out of {scale}, from # reviews}}',
    'summary.too_few' => '{count, plural, =1 {One review so far: an average is shown from {minimum} reviews.} other {# reviews so far: an average is shown from {minimum} reviews.}}',
    'summary.criterion' => '{count, plural, =1 {{average} out of {scale}, one rating} other {{average} out of {scale}, # ratings}}',
    'summary.times' => '{count, plural, =1 {once} other {# times}}',
    'form.superlatives' => '{count, plural, =1 {One superlative, if you wish} other {Up to # superlatives, if you wish}}',
];
