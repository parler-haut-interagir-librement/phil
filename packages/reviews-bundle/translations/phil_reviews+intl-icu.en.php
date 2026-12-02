<?php

declare(strict_types=1);

/*
 * The labels of the domain `phil_reviews` that follow a count, in English, in ICU MessageFormat: `{count}` chooses
 * the plural form and `#` prints it in the number format of the locale.
 */
return [
    'page.reviews' => '{count, plural, =0 {No review yet} =1 {One review} one {# review} other {# reviews}}',
    'summary.average' => '{count, plural, =1 {{average} out of {scale}, from one review} one {{average} out of {scale}, from # review} other {{average} out of {scale}, from # reviews}}',
    'summary.too_few' => '{count, plural, =1 {One review so far: an average is shown from {minimum} reviews.} one {# review so far: an average is shown from {minimum} reviews.} other {# reviews so far: an average is shown from {minimum} reviews.}}',
    'summary.criterion' => '{count, plural, =1 {{average} out of {scale}, one rating} one {{average} out of {scale}, # rating} other {{average} out of {scale}, # ratings}}',
    'summary.times' => '{count, plural, =1 {once} one {# time} other {# times}}',
    'form.superlatives' => '{count, plural, =1 {One superlative, if you wish} one {Up to # superlative, if you wish} other {Up to # superlatives, if you wish}}',
];
