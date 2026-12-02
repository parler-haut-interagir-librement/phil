<?php

declare(strict_types=1);

/*
 * The labels of the domain `phil_certificates` that follow a count, in English, in ICU MessageFormat: `{count}` chooses
 * the plural form and `#` prints it in the number format of the locale.
 */
return [
    'course.validity' => '{count, plural, =1 {A certificate is valid for a month.} one {A certificate is valid for # month.} other {A certificate is valid for # months.}}',
    'course.certificates' => '{count, plural, =0 {No certificate is listed.} =1 {One certificate is listed.} one {# certificate is listed.} other {# certificates are listed.}}',
];
