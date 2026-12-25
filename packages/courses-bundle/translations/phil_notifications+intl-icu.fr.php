<?php

declare(strict_types=1);

/*
 * The title of the domain `phil_notifications` that names the learner, in French, in ICU MessageFormat: `{actor_known}`
 * is `no` for a learner erased since, or without a name in the directory.
 */
return [
    'courses.training.overdue_manager.title' => '{actor_known, select, yes {En retard pour {actor} : {subject}} other {En retard dans votre équipe : {subject}}}',
];
