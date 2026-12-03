<?php

declare(strict_types=1);

/*
 * The trial's own packages first, then the bootstrap of the monorepo: Composer prepends each autoloader it registers,
 * so the monorepo's, registered last, answers first, and the classes the trial installs a second time (Symfony's
 * components) still come from the monorepo. Only Playwright's classes come from here.
 */

$trial = __DIR__.'/vendor/autoload.php';

if (!is_file($trial)) {
    throw new RuntimeException('Run `composer install` and `vendor/bin/playwright-install` in '.__DIR__.' first.');
}

require $trial;
require dirname(__DIR__, 2).'/tests/bootstrap.php';
