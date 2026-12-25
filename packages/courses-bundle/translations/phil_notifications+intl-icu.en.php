<?php

declare(strict_types=1);

/*
 * The title of the domain `phil_notifications` that names the learner, in English, in ICU MessageFormat: `{actor_known}`
 * is `no` for a learner erased since, or without a name in the directory.
 */
return [
    'courses.training.overdue_manager.title' => '{actor_known, select, yes {Overdue for {actor}: {subject}} other {Overdue in your team: {subject}}}',
];
