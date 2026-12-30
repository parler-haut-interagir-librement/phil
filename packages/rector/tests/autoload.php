<?php

declare(strict_types=1);

use Rector\Testing\PHPUnit\AbstractRectorTestCase;

/*
 * In the monorepo, Rector lives in its own vendor-bin; the package installed on its own requires it in development.
 */
if (!class_exists(AbstractRectorTestCase::class)) {
    require_once dirname(__DIR__, 3).'/vendor-bin/rector/vendor/autoload.php';
}
