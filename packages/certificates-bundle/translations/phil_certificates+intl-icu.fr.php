<?php

declare(strict_types=1);

/*
 * The labels of the domain `phil_certificates` that follow a count, in French, in ICU MessageFormat: `{count}` chooses
 * the plural form and `#` prints it in the number format of the locale.
 */
return [
    'course.validity' => '{count, plural, =1 {Un certificat est valide un mois.} one {Un certificat est valide # mois.} other {Un certificat est valide # mois.}}',
    'course.certificates' => '{count, plural, =0 {Aucun certificat n’est inscrit.} =1 {Un certificat est inscrit.} one {# certificat est inscrit.} other {# certificats sont inscrits.}}',
];
